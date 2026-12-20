<?php

namespace App\Models;

use App\Services\Finance\TreasuryService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OperasionalPay extends Model
{
    use HasFactory;

    protected $table = 'operasional_pays';

    public const APPROVAL_PENDING = 'PENDING';
    public const APPROVAL_APPROVED = 'APPROVED';
    public const APPROVAL_REJECTED = 'REJECTED';

    public const APPROVAL_STATUS_LABELS = [
        self::APPROVAL_PENDING  => 'Menunggu ACC',
        self::APPROVAL_APPROVED => 'Disetujui',
        self::APPROVAL_REJECTED => 'Ditolak',
    ];

    public const SATUAN_OPTIONS = [
        'pcs'   => 'pcs',
        'unit'  => 'unit',
        'box'   => 'box',
        'pack'  => 'pack',
        'set'   => 'set',
        'liter' => 'liter',
        'meter' => 'meter',
        'kg'    => 'kg',
        'roll'  => 'roll',
        'ls'    => 'ls',
    ];

    /**
     * Preset kategori operasional universal beserta kode COA saran default (Debit).
     *
     * @var array<string, array{coa_code: string, color: string}>
     */
    public const KATEGORI_PRESETS = [
        'Rumah Tangga & Perlengkapan Kantor'    => ['coa_code' => '602.214', 'color' => 'info'],
        'ATK & Materai Kantor'                  => ['coa_code' => '602.211', 'color' => 'info'],
        'Inventaris & Peralatan Kantor'         => ['coa_code' => '102.302', 'color' => 'primary'],
        'BBM, Tol, Parkir & Transportasi'       => ['coa_code' => '602.201', 'color' => 'warning'],
        'Perawatan Mesin & Fasilitas Pabrik'    => ['coa_code' => '602.206', 'color' => 'warning'],
        'Utilitas (Listrik, Air, Internet & Telp)' => ['coa_code' => '602.301', 'color' => 'gray'],
        'Konsumsi, Jamuan & P3K'                => ['coa_code' => '602.215', 'color' => 'success'],
        'Pengiriman & Ekspedisi'                => ['coa_code' => '602.204', 'color' => 'gray'],
        'Operasional Umum / Lainnya'            => ['coa_code' => '602.210', 'color' => 'gray'],
        'Komisi Sales'                          => ['coa_code' => '601.002', 'color' => 'warning'],
    ];

    protected $fillable = [
        'kode_transaksi',
        'gudang',
        'periode',
        'tanggal_transaksi',
        'account_kas_id',
        'account_beban_id',
        'karyawan_id',
        'departemen_id',
        'supplier_id',
        'penerima_nama',
        'nominal',
        'nopol',
        'odometer',
        'mesin',
        'jenis',
        'kode',
        'keterangan',
        'bukti_struk',
        'status',
        'approval_status',
        'requested_by',
        'approved_by',
        'approved_at',
        'approval_notes',
        'rejected_by',
        'rejected_at',
        'rejected_reason',
    ];

    protected $casts = [
        'tanggal_transaksi' => 'date',
        'nominal'           => 'float',
        'approved_at'       => 'datetime',
        'rejected_at'       => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (OperasionalPay $record): void {
            if (empty($record->kode_transaksi) || $record->kode_transaksi === 'AUTO') {
                $record->kode_transaksi = app(TreasuryService::class)->generateKodeOperasional(
                    $record->tanggal_transaksi ? Carbon::parse($record->tanggal_transaksi) : null
                );
            }

            if (empty($record->periode)) {
                $record->periode = $record->tanggal_transaksi
                    ? Carbon::parse($record->tanggal_transaksi)->format('Y-m')
                    : now()->format('Y-m');
            }

            if (empty($record->approval_status)) {
                $record->approval_status = self::APPROVAL_APPROVED;
            }
        });
    }

    public static function kategoriOptions(bool $includeKomisi = true): array
    {
        $options = [];
        foreach (array_keys(self::KATEGORI_PRESETS) as $label) {
            if (! $includeKomisi && $label === 'Komisi Sales') {
                continue;
            }
            $options[$label] = $label;
        }

        return $options;
    }

    public static function kategoriColor(?string $jenis): string
    {
        if (! $jenis) {
            return 'gray';
        }
        if (str_contains(strtoupper($jenis), 'KOMISI')) {
            return 'warning';
        }

        return self::KATEGORI_PRESETS[$jenis]['color'] ?? 'gray';
    }

    public static function suggestedCoaIdForKategori(?string $kategori): ?int
    {
        if (! $kategori) {
            return null;
        }

        $code = self::KATEGORI_PRESETS[$kategori]['coa_code'] ?? null;
        if (! $code) {
            return null;
        }

        return MasterCOA::query()
            ->where('status', 'aktif')
            ->where(function (Builder $q) use ($code) {
                $q->where('kode_akun', $code)
                    ->orWhere('kode_akun', 'like', $code . '%');
            })
            ->orderByRaw('CASE WHEN kode_akun = ? THEN 0 ELSE 1 END', [$code])
            ->value('id');
    }

    public static function defaultKasKecilCoaId(): ?int
    {
        return MasterCOA::query()
            ->whereIn('kode_akun', ['101.001', '1116'])
            ->where('status', 'aktif')
            ->where(function (Builder $p) {
                $p->where('posting', 'Yes')
                    ->orWhereNull('posting')
                    ->orWhere('posting', '');
            })
            ->orderByRaw("FIELD(kode_akun, '101.001', '1116')")
            ->value('id')
            ?? MasterCOA::query()
                ->where('account_class', 'like', '%Cash%')
                ->where('status', 'aktif')
                ->orderBy('kode_akun')
                ->value('id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('approval_status', self::APPROVAL_APPROVED)
                ->orWhereNull('approval_status');
        });
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('approval_status', self::APPROVAL_PENDING);
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('approval_status', self::APPROVAL_REJECTED);
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED || empty($this->approval_status);
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    public function getDisplayPenerimaAttribute(): string
    {
        if (filled($this->penerima_nama)) {
            return (string) $this->penerima_nama;
        }
        if ($this->supplier?->nama_supplier) {
            return (string) $this->supplier->nama_supplier;
        }

        return '-';
    }

    public function getItemsSummaryAttribute(): string
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        if ($items->isEmpty()) {
            return '-';
        }

        return $items
            ->map(function (OperasionalPayItem $it): string {
                $qty = fmod((float) $it->qty, 1.0) == 0.0
                    ? number_format((float) $it->qty, 0, ',', '.')
                    : number_format((float) $it->qty, 2, ',', '.');

                return "{$it->nama_item} ({$qty} {$it->satuan})";
            })
            ->implode(', ');
    }

    public function items()
    {
        return $this->hasMany(OperasionalPayItem::class, 'operasional_pay_id')->orderBy('id');
    }

    public function accountKas()
    {
        return $this->belongsTo(MasterCOA::class, 'account_kas_id');
    }

    public function accountBeban()
    {
        return $this->belongsTo(MasterCOA::class, 'account_beban_id');
    }

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function departemen()
    {
        return $this->belongsTo(MasterDepartemen::class, 'departemen_id');
    }

    public function supplier()
    {
        return $this->belongsTo(MasterSupplier::class, 'supplier_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejector()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
