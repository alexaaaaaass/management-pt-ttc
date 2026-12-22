<?php

namespace App\Models;

use App\Models\PoBillingItem;
use App\Models\PoBillPay;
use App\Services\Finance\PoBillingService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class PoBilling extends Model
{
    public const SOURCE_PO_LPB = 'PO_LPB';
    public const SOURCE_SUBCOUNT_IN = 'SUBCOUNT_IN';
    public const SOURCE_VENDOR_JASA = 'VENDOR_JASA';

    public const SOURCE_OPTIONS = [
        self::SOURCE_PO_LPB      => 'Penerimaan Barang (PO / LPB)',
        self::SOURCE_SUBCOUNT_IN => 'Penerimaan Subcount (Subcount In)',
        self::SOURCE_VENDOR_JASA => 'Tagihan Vendor Barang & Jasa (Non-PO)',
    ];

    protected $fillable = [
        'kode_tagihan',
        'source_type',
        'penerimaan_barang_id',
        'purchase_order_id',
        'subcount_in_id',
        'subcount_out_id',
        'supplier_id',
        'coa_beban_id',
        'coa_dp_id',
        'karyawan_id',
        'invoice_vendor',
        'periode',
        'tanggal_transaksi',
        'tanggal_jatuh_tempo',
        'keterangan',
        'bukti_tagihan',
        'bukti_dp',
        'total_barang',
        'ppn_rate',
        'ppn',
        'pph23_rate',
        'pph23',
        'ongkir',
        'dp',
        'grand_total',
    ];

    protected $casts = [
        'tanggal_transaksi'   => 'date',
        'tanggal_jatuh_tempo' => 'date',
        'total_barang'        => 'float',
        'ppn_rate'            => 'float',
        'ppn'                 => 'float',
        'pph23_rate'          => 'float',
        'pph23'               => 'float',
        'ongkir'              => 'float',
        'dp'                  => 'float',
        'grand_total'         => 'float',
    ];

    public function penerimaanBarang()
    {
        return $this->belongsTo(PenerimaanBarang::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function subcountIn()
    {
        return $this->belongsTo(SubcountIn::class, 'subcount_in_id');
    }

    public function subcountOut()
    {
        return $this->belongsTo(SubcountOut::class, 'subcount_out_id');
    }

    public function supplier()
    {
        return $this->belongsTo(MasterSupplier::class, 'supplier_id');
    }

    public function coaBeban()
    {
        return $this->belongsTo(MasterCOA::class, 'coa_beban_id');
    }

    public function coaDp()
    {
        return $this->belongsTo(MasterCOA::class, 'coa_dp_id');
    }

    public function items()
    {
        return $this->hasMany(PoBillingItem::class);
    }

    public function payments()
    {
        return $this->hasMany(PoBillPay::class, 'po_billing_id');
    }

    public function hasTagihanProof(): bool
    {
        return filled($this->bukti_tagihan);
    }

    public function isTagihanProofPdf(): bool
    {
        return strtolower((string) pathinfo((string) $this->bukti_tagihan, PATHINFO_EXTENSION)) === 'pdf';
    }

    public function tagihanProofUrl(): ?string
    {
        return $this->hasTagihanProof()
            ? route('po-billing.proof.show', ['poBilling' => $this, 'type' => 'tagihan'])
            : null;
    }

    public function tagihanProofDownloadUrl(): ?string
    {
        return $this->hasTagihanProof()
            ? route('po-billing.proof.download', ['poBilling' => $this, 'type' => 'tagihan'])
            : null;
    }

    public function hasDpProof(): bool
    {
        return filled($this->bukti_dp);
    }

    public function isDpProofPdf(): bool
    {
        return strtolower((string) pathinfo((string) $this->bukti_dp, PATHINFO_EXTENSION)) === 'pdf';
    }

    public function dpProofUrl(): ?string
    {
        return $this->hasDpProof()
            ? route('po-billing.proof.show', ['poBilling' => $this, 'type' => 'dp'])
            : null;
    }

    public function dpProofDownloadUrl(): ?string
    {
        return $this->hasDpProof()
            ? route('po-billing.proof.download', ['poBilling' => $this, 'type' => 'dp'])
            : null;
    }

    public function isSubcount(): bool
    {
        return $this->source_type === self::SOURCE_SUBCOUNT_IN || ! empty($this->subcount_in_id);
    }

    public function isVendorJasa(): bool
    {
        return $this->source_type === self::SOURCE_VENDOR_JASA;
    }

    public function getSourceLabelAttribute(): string
    {
        if ($this->isVendorJasa()) {
            return 'Vendor Barang & Jasa';
        }

        return $this->isSubcount() ? 'Subcount' : 'PO / LPB';
    }

    public function getSourceReferenceAttribute(): string
    {
        if ($this->isVendorJasa()) {
            return $this->invoice_vendor
                ?: ($this->coaBeban ? trim((string) $this->coaBeban->kode_akun) : 'Non-PO');
        }

        if ($this->isSubcount()) {
            return $this->subcountIn?->no_subcount
                ?? $this->subcountOut?->surat_jalan_subcount
                ?? '-';
        }

        return $this->purchaseOrder?->no_po
            ?? $this->penerimaanBarang?->no_penerimaan
            ?? '-';
    }

    public function getTotalPaymentAttribute(): float
    {
        return (float) $this->payments()->sum('total_pembayaran');
    }

    public function getSisaTagihanAttribute(): float
    {
        return max(0.0, round((float) $this->grand_total - $this->total_payment, 2));
    }

    public function getStatusAttribute(): string
    {
        if ($this->sisa_tagihan <= 0.0 && (float) $this->grand_total > 0) {
            return 'Paid';
        } elseif ($this->total_payment > 0.0) {
            return 'Partial';
        }
        return 'Unpaid';
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->kode_tagihan) || $model->kode_tagihan === 'AUTO') {
                $model->kode_tagihan = app(PoBillingService::class)->generateKodeTagihan();
            }
        });

        static::deleting(function ($model) {
            if ($model->payments()->exists()) {
                throw new \Exception('Tidak dapat menghapus Tagihan Supplier karena sudah memiliki riwayat pembayaran.');
            }
        });
    }
}