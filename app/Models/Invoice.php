<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use App\Services\Finance\InvoiceService;

class Invoice extends Model
{
    protected $fillable = [
        'kode_invoice',
        'surat_jalan_id',
        'customer_id',
        'sales_order_id',
        'no_po_customer',
        'tanggal_invoice',
        'tanggal_jatuh_tempo',
        'subtotal',
        'diskon',
        'ppn',
        'ongkir',
        'uang_muka',
        'grand_total',
        'total_payment',
        'sisa_tagihan',
        'status',
        'is_printed',
        'catatan',
        'order_id',
        'dibuat_oleh',
        'created_by',
        'approval_status',
        'approved_by',
        'approved_at',
        'approval_note',
        'kepada',
        'terms_conditions',
        'bank_accounts',
        'terbilang_override',
        'potongan',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'diskon' => 'float',
        'potongan' => 'float',
        'ppn' => 'float',
        'ongkir' => 'float',
        'uang_muka' => 'float',
        'grand_total' => 'float',
        'total_payment' => 'float',
        'sisa_tagihan' => 'float',
        'approved_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATION
    |--------------------------------------------------------------------------
    */

    public function suratJalan()
    {
        return $this->belongsTo(SuratJalan::class);
    }

    public function payments()
    {
        return $this->hasMany(
            InvPayment::class,
            'invoice_id'
        );
    }

    public function customer()
    {
        return $this->belongsTo(
            \App\Models\Customer::class
        );
    }

    public function salesOrder()
    {
        return $this->belongsTo(
            \App\Models\SalesOrder::class
        )->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function logs()
    {
        return $this->hasMany(InvoiceLog::class, 'invoice_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function getIsApprovedAttribute(): bool
    {
        return strtoupper((string) ($this->approval_status ?? 'PENDING')) === 'APPROVED'
            && ($this->approved_at !== null || $this->approved_by !== null);
    }

    public function getIssuerNameAttribute(): string
    {
        return $this->creator?->name
            ?: ($this->dibuat_oleh ?: 'Sistem / Data Lama');
    }

    /**
     * Susun timeline audit kronologis lengkap (penerbitan, approval, update, & pembayaran)
     * dengan fallback otomatis untuk invoice lama sebelum tabel invoice_logs tersedia.
     *
     * @return array<int, array{action: string, tone: string, title: string, actor: string, actor_meta: ?string, timestamp: string, description: ?string, is_legacy: bool}>
     */
    public function buildAuditTimeline(): array
    {
        $this->loadMissing([
            'creator',
            'approver',
            'customer',
            'logs.user',
            'payments.creator',
            'payments.karyawan',
            'payments.metodeBayar',
            'payments.coa',
        ]);

        $tz = config('app.timezone', 'Asia/Jakarta') ?: 'Asia/Jakarta';
        $fmtDateTime = static function ($dt, bool $dateOnly = false) use ($tz): string {
            if (! $dt) {
                return '-';
            }
            $c = Carbon::parse($dt)->timezone($tz)->locale('id');

            return $dateOnly
                ? $c->translatedFormat('d M Y')
                : $c->translatedFormat('d M Y · H:i') . ' WIB';
        };

        $entries = [];
        $loggedActions = [];
        $loggedPaymentIds = [];

        foreach ($this->logs as $log) {
            $loggedActions[$log->action] = true;
            if (! empty($log->meta['payment_id'])) {
                $loggedPaymentIds[(int) $log->meta['payment_id']] = true;
            }

            $entries[] = [
                'sort_at'     => $log->created_at ? $log->created_at->getTimestamp() : 0,
                'sort_seq'    => (int) $log->id,
                'action'      => $log->action,
                'tone'        => self::timelineToneForAction($log->action),
                'title'       => $log->title,
                'actor'       => $log->user?->name ?: ($log->actor_name ?: 'Sistem'),
                'actor_meta'  => $log->meta['actor_meta'] ?? null,
                'timestamp'   => $fmtDateTime($log->created_at),
                'description' => $log->description,
                'is_legacy'   => false,
            ];
        }

        // Fallback 1: Penerbitan untuk invoice lama yang dibuat sebelum tabel invoice_logs ada
        if (empty($loggedActions[InvoiceLog::ACTION_CREATED])) {
            $createdAt = $this->created_at ?: $this->tanggal_invoice;
            $dateOnly = $this->created_at === null;
            $desc = 'Tagihan diterbitkan senilai Rp ' . number_format((float) ($this->grand_total ?? 0), 0, ',', '.');
            if (($this->uang_muka ?? 0) > 0) {
                $desc .= ' (termasuk DP awal Rp ' . number_format((float) $this->uang_muka, 0, ',', '.') . ')';
            }

            $entries[] = [
                'sort_at'     => $createdAt ? Carbon::parse($createdAt)->getTimestamp() : 0,
                'sort_seq'    => -1000,
                'action'      => InvoiceLog::ACTION_CREATED,
                'tone'        => 'blue',
                'title'       => 'Invoice diterbitkan',
                'actor'       => $this->issuer_name,
                'actor_meta'  => null,
                'timestamp'   => $fmtDateTime($createdAt, $dateOnly),
                'description' => $desc,
                'is_legacy'   => true,
            ];
        }

        // Fallback 2: Approval jika ada pada kolom invoice namun belum tercatat di invoice_logs
        if ($this->is_approved && empty($loggedActions[InvoiceLog::ACTION_APPROVED])) {
            $entries[] = [
                'sort_at'     => $this->approved_at ? $this->approved_at->getTimestamp() : 1,
                'sort_seq'    => -500,
                'action'      => InvoiceLog::ACTION_APPROVED,
                'tone'        => 'emerald',
                'title'       => 'Invoice disetujui (Approved)',
                'actor'       => $this->approver?->name ?: 'Direktur / Super Admin',
                'actor_meta'  => null,
                'timestamp'   => $fmtDateTime($this->approved_at),
                'description' => $this->approval_note ?: 'Disetujui untuk penagihan.',
                'is_legacy'   => true,
            ];
        }

        // Fallback 3: Pembayaran lama yang belum tercatat di invoice_logs
        foreach ($this->payments->sortBy('tanggal_bayar')->values() as $payment) {
            if (isset($loggedPaymentIds[(int) $payment->id])) {
                continue;
            }

            $payTime = $payment->created_at ?: $payment->tanggal_bayar;
            $dateOnly = $payment->created_at === null;
            $metode = $payment->metodeBayar?->metode_pembayaran ?: 'Pembayaran';
            $coa = $payment->coa?->nama_akun;
            $penerima = $payment->karyawan?->nama;
            $inputBy = $payment->creator?->name;

            $parts = [
                'Rp ' . number_format((float) ($payment->nominal_bayar ?? 0), 0, ',', '.'),
                'Tgl bayar ' . ($payment->tanggal_bayar ? Carbon::parse($payment->tanggal_bayar)->format('d/m/Y') : '-'),
                $metode . ($coa ? " ({$coa})" : ''),
            ];
            if ($penerima && $inputBy && $penerima !== $inputBy) {
                $parts[] = "Diterima oleh {$penerima}";
            }

            $entries[] = [
                'sort_at'     => $payTime ? Carbon::parse($payTime)->getTimestamp() : 2,
                'sort_seq'    => -100 + (int) $payment->id,
                'action'      => InvoiceLog::ACTION_PAYMENT_RECORDED,
                'tone'        => 'emerald',
                'title'       => 'Pembayaran diterima',
                'actor'       => $inputBy ?: ($penerima ?: 'Admin Finance'),
                'actor_meta'  => $penerima && ! $inputBy ? 'Penerima pembayaran' : null,
                'timestamp'   => $fmtDateTime($payTime, $dateOnly),
                'description' => implode(' · ', $parts),
                'is_legacy'   => true,
            ];
        }

        // Fallback 4: Milestone Lunas untuk invoice lama berstatus Paid
        if (strtolower((string) $this->status) === 'paid' && empty($loggedActions[InvoiceLog::ACTION_PAID])) {
            $lastPay = $this->payments->where('status', 'SUCCESS')->sortByDesc('tanggal_bayar')->first();
            $paidAt = $lastPay?->created_at ?? $lastPay?->tanggal_bayar ?? $this->updated_at;
            $entries[] = [
                'sort_at'     => $paidAt ? Carbon::parse($paidAt)->getTimestamp() + 1 : PHP_INT_MAX,
                'sort_seq'    => 999999,
                'action'      => InvoiceLog::ACTION_PAID,
                'tone'        => 'emerald',
                'title'       => 'Invoice lunas (PAID)',
                'actor'       => $lastPay?->creator?->name ?: ($lastPay?->karyawan?->nama ?: $this->issuer_name),
                'actor_meta'  => null,
                'timestamp'   => $fmtDateTime($paidAt, $paidAt === $lastPay?->tanggal_bayar && $lastPay?->created_at === null),
                'description' => 'Total tagihan Rp ' . number_format((float) ($this->grand_total ?? 0), 0, ',', '.') . ' telah terpenuhi.',
                'is_legacy'   => true,
            ];
        }

        usort($entries, fn (array $a, array $b) => ($a['sort_at'] <=> $b['sort_at']) ?: ($a['sort_seq'] <=> $b['sort_seq']));

        return array_map(function (array $entry): array {
            unset($entry['sort_at'], $entry['sort_seq']);

            return $entry;
        }, $entries);
    }

    protected static function timelineToneForAction(string $action): string
    {
        return match ($action) {
            InvoiceLog::ACTION_CREATED => 'blue',
            InvoiceLog::ACTION_APPROVED,
            InvoiceLog::ACTION_PAYMENT_RECORDED,
            InvoiceLog::ACTION_PAID => 'emerald',
            InvoiceLog::ACTION_APPROVAL_REVOKED,
            InvoiceLog::ACTION_PAYMENT_DELETED => 'rose',
            InvoiceLog::ACTION_PPN_TOGGLED,
            InvoiceLog::ACTION_UPDATED,
            InvoiceLog::ACTION_PAYMENT_UPDATED => 'amber',
            default => 'gray',
        };
    }
    
    public static function penyebut($nilai)
    {
        $nilai = abs($nilai);
        $huruf = array("", "Satu", "Dua", "Tiga", "Empat", "Lima", "Enam", "Tujuh", "Delapan", "Sembilan", "Sepuluh", "Sebelas");
        $temp = "";
        if ($nilai < 12) {
            $temp = " " . $huruf[$nilai];
        } else if ($nilai < 20) {
            $temp = self::penyebut($nilai - 10) . " Belas";
        } else if ($nilai < 100) {
            $temp = self::penyebut(floor($nilai / 10)) . " Puluh" . self::penyebut($nilai % 10);
        } else if ($nilai < 200) {
            $temp = " Seratus" . self::penyebut($nilai - 100);
        } else if ($nilai < 1000) {
            $temp = self::penyebut(floor($nilai / 100)) . " Ratus" . self::penyebut($nilai % 100);
        } else if ($nilai < 2000) {
            $temp = " Seribu" . self::penyebut($nilai - 1000);
        } else if ($nilai < 1000000) {
            $temp = self::penyebut(floor($nilai / 1000)) . " Ribu" . self::penyebut($nilai % 1000);
        } else if ($nilai < 1000000000) {
            $temp = self::penyebut(floor($nilai / 1000000)) . " Juta" . self::penyebut($nilai % 1000000);
        } else if ($nilai < 1000000000000) {
            $temp = self::penyebut(floor($nilai / 1000000000)) . " Milyar" . self::penyebut(fmod($nilai, 1000000000));
        } else if ($nilai < 1000000000000000) {
            $temp = self::penyebut(floor($nilai / 1000000000000)) . " Triliun" . self::penyebut(fmod($nilai, 1000000000000));
        }
        return $temp;
    }

    public function getTerbilangFormattedAttribute()
    {
        if (!empty($this->terbilang_override)) {
            return $this->terbilang_override;
        }

        $target = $this->sisa_tagihan > 0 ? $this->sisa_tagihan : $this->grand_total;
        if ($target <= 0) return 'Nol Rupiah';

        $hasil = trim(self::penyebut($target));
        return preg_replace('/\s+/', ' ', $hasil) . ' Rupiah';
    }

    /*
    |--------------------------------------------------------------------------
    | BOOTED & MODEL HOOKS
    |--------------------------------------------------------------------------
    */

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->kode_invoice) || $model->kode_invoice === 'AUTO') {
                $model->kode_invoice = app(InvoiceService::class)->generateKodeInvoice();
            }

            if (empty($model->created_by) && auth()->check()) {
                $model->created_by = auth()->id();
            }

            if (empty($model->dibuat_oleh) && auth()->check()) {
                $model->dibuat_oleh = auth()->user()?->name;
            }

            if (empty($model->approval_status)) {
                $model->approval_status = 'PENDING';
            }
        });

        static::created(function (self $model) {
            $desc = 'Tagihan diterbitkan senilai Rp ' . number_format((float) ($model->grand_total ?? 0), 0, ',', '.');
            if (($model->uang_muka ?? 0) > 0) {
                $desc .= ' (DP awal Rp ' . number_format((float) $model->uang_muka, 0, ',', '.') . ')';
            }

            InvoiceLog::record(
                invoice: $model,
                action: InvoiceLog::ACTION_CREATED,
                title: 'Invoice diterbitkan',
                description: $desc,
                meta: [
                    'grand_total' => (float) ($model->grand_total ?? 0),
                    'uang_muka'   => (float) ($model->uang_muka ?? 0),
                ],
                actorNameFallback: $model->dibuat_oleh ?: 'Sistem'
            );
        });

        // Proteksi hapus ditangani oleh InvoiceObserver::deleting()
        // untuk menghindari duplikasi pengecekan.
    }

    public function refreshPayment(): void
    {
        app(InvoiceService::class)->refreshInvoicePayment($this);
    }
}