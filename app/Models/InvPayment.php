<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvPayment extends Model
{
    use HasFactory;

    protected $fillable = [

        'invoice_id',

        'metode_bayar_id',

        'coa_id',

        'karyawan_id',

        'created_by',

        'tanggal_bayar',

        'nominal_bayar',

        'keterangan',

        'status',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATION
    |--------------------------------------------------------------------------
    */

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function metodeBayar()
    {
        return $this->belongsTo(
            MetodeBayar::class
        );
    }

    public function coa()
    {
        return $this->belongsTo(
            MasterCOA::class,
            'coa_id'
        );
    }

    public function karyawan()
    {
        return $this->belongsTo(
            Karyawan::class
        );
    }

    public function creator()
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            if (! $payment->status) {
                $payment->status = 'SUCCESS';
            }

            if (empty($payment->created_by) && auth()->check()) {
                $payment->created_by = auth()->id();
            }
        });

        static::created(function (self $payment) {
            $invoice = $payment->invoice;
            if (! $invoice) {
                return;
            }

            $invoice->refreshPayment();
            $payment->loadMissing(['metodeBayar', 'coa', 'karyawan', 'creator']);

            $metode = $payment->metodeBayar?->metode_pembayaran ?: 'Pembayaran';
            $coa = $payment->coa?->nama_akun;
            $penerima = $payment->karyawan?->nama;
            $inputBy = $payment->creator?->name ?: auth()->user()?->name;
            $tglBayar = $payment->tanggal_bayar
                ? \Carbon\Carbon::parse($payment->tanggal_bayar)->format('d/m/Y')
                : '-';

            $parts = [
                'Rp ' . number_format((float) ($payment->nominal_bayar ?? 0), 0, ',', '.'),
                "Tgl bayar {$tglBayar}",
                $metode . ($coa ? " ({$coa})" : ''),
            ];
            if ($penerima) {
                $parts[] = "Diterima oleh {$penerima}";
            }

            InvoiceLog::record(
                invoice: $invoice,
                action: InvoiceLog::ACTION_PAYMENT_RECORDED,
                title: 'Pembayaran dicatat',
                description: implode(' · ', $parts),
                meta: [
                    'payment_id'    => $payment->id,
                    'nominal_bayar' => (float) ($payment->nominal_bayar ?? 0),
                    'tanggal_bayar' => (string) $payment->tanggal_bayar,
                    'penerima'      => $penerima,
                    'actor_meta'    => $inputBy ? 'Diinput oleh' : 'Penerima pembayaran',
                ],
                actorNameFallback: $penerima ?: 'Admin Finance'
            );

            $freshInvoice = $invoice->fresh();
            if ($freshInvoice && strtolower((string) $freshInvoice->status) === 'paid') {
                InvoiceLog::record(
                    invoice: $freshInvoice,
                    action: InvoiceLog::ACTION_PAID,
                    title: 'Invoice lunas (PAID)',
                    description: 'Seluruh tagihan Rp ' . number_format((float) ($freshInvoice->grand_total ?? 0), 0, ',', '.') . ' telah dilunasi.',
                    meta: [
                        'payment_id'  => $payment->id,
                        'grand_total' => (float) ($freshInvoice->grand_total ?? 0),
                    ],
                    actorNameFallback: $penerima ?: 'Admin Finance'
                );
            }
        });

        static::updated(function (self $payment) {
            $invoice = $payment->invoice;
            if (! $invoice) {
                return;
            }

            $invoice->refreshPayment();

            if ($payment->wasChanged(['nominal_bayar', 'tanggal_bayar', 'status', 'metode_bayar_id', 'coa_id'])) {
                $tglBayar = $payment->tanggal_bayar
                    ? \Carbon\Carbon::parse($payment->tanggal_bayar)->format('d/m/Y')
                    : '-';

                InvoiceLog::record(
                    invoice: $invoice,
                    action: InvoiceLog::ACTION_PAYMENT_UPDATED,
                    title: 'Pembayaran diperbarui',
                    description: 'Nominal Rp ' . number_format((float) ($payment->nominal_bayar ?? 0), 0, ',', '.') . " · Tgl bayar {$tglBayar} · Status {$payment->status}",
                    meta: [
                        'payment_id'    => $payment->id,
                        'nominal_bayar' => (float) ($payment->nominal_bayar ?? 0),
                    ]
                );
            }
        });

        static::deleted(function (self $payment) {
            app(\App\Services\Finance\TreasuryService::class)->deleteInvPayment($payment);

            $invoice = $payment->invoice;
            if (! $invoice) {
                return;
            }

            $invoice->refreshPayment();

            $tglBayar = $payment->tanggal_bayar
                ? \Carbon\Carbon::parse($payment->tanggal_bayar)->format('d/m/Y')
                : '-';

            InvoiceLog::record(
                invoice: $invoice,
                action: InvoiceLog::ACTION_PAYMENT_DELETED,
                title: 'Pembayaran dihapus',
                description: 'Nominal Rp ' . number_format((float) ($payment->nominal_bayar ?? 0), 0, ',', '.') . " (tgl bayar {$tglBayar}) dibatalkan.",
                meta: [
                    'payment_id'    => $payment->id,
                    'nominal_bayar' => (float) ($payment->nominal_bayar ?? 0),
                ]
            );
        });
    }

   
}