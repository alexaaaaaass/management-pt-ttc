<?php

namespace App\Models;

use App\Models\Concerns\HasDigitalApprovals;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderConfirmation extends Model
{
    use HasDigitalApprovals, HasFactory;

    protected $fillable = [
        'approval_form_id',
        'order_id',
        'doc_no',
        'customer_id',
        'tax_type',
        'tanggal',
        'lead_time',
        'subtotal',
        'biaya_plate_total',
        'diskon',
        'grand_total',
        'terms_conditions',
        'catatan',
        'status',
        'disetujui_customer',
        'diketahui_ttc',
        'sales_order_id',
        'created_by',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'subtotal' => 'decimal:2',
        'biaya_plate_total' => 'decimal:2',
        'diskon' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    public function approvalForm(): BelongsTo
    {
        return $this->belongsTo(ApprovalForm::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderConfirmationItem::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class, 'order_confirmation_id');
    }

    /**
     * Hitung status progres penerbitan Sales Order untuk seluruh item penawaran
     */
    public function getSoConversionStatusAttribute(): array
    {
        $totalItems = $this->items()->count();
        $totalSo = $this->salesOrders()->count();

        if ($totalSo === 0) {
            return [
                'status' => 'belum_so',
                'label'  => 'Belum Terbit SO',
                'color'  => 'gray',
            ];
        }

        if ($totalItems > 0 && ($totalSo >= $totalItems || $this->sales_order_id !== null)) {
            return [
                'status' => 'full_so',
                'label'  => "SO Terbit ({$this->order_id})",
                'color'  => 'success',
            ];
        }

        return [
            'status' => 'partial_so',
            'label'  => "Sebagian SO ({$totalSo}/{$totalItems})",
            'color'  => 'warning',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Hitung ulang subtotal dan grand_total
     */
    public function recalculateTotals(): void
    {
        $subtotal = (float) $this->items()->sum('total');
        $biayaPlateTotal = (float) $this->items()
            ->where('plate_charge_mode', 'separate_charge')
            ->sum('biaya_plate_terpisah');
        $grandTotal = max(0, $subtotal + $biayaPlateTotal - (float) ($this->diskon ?? 0));

        $this->updateQuietly([
            'subtotal' => $subtotal,
            'biaya_plate_total' => $biayaPlateTotal,
            'grand_total' => $grandTotal,
        ]);
    }

    /**
     * Generate Nomor Dokumen SC/OC Otomatis (Sesuai Bismillah MACRO.xlsm: SC-YY-ROMAWI-CustID-UrutanCustomer)
     * Contoh format: SC-26-VII-C006-003
     */
    public static function generateDocNo(?Customer $customer = null, ?string $orderId = null): string
    {
        if ($orderId && str_starts_with($orderId, 'OR-')) {
            return 'SC-' . substr($orderId, 3);
        }

        $year = date('y');
        $monthRoman = ApprovalForm::toRoman((int) date('n'));
        $custCode = $customer ? ($customer->kode_customer ?: 'C' . str_pad($customer->id, 3, '0', STR_PAD_LEFT)) : 'C001';

        $prefix = "SC-{$year}-{$monthRoman}-{$custCode}-";
        $countForCustomer = $customer
            ? (self::where('customer_id', $customer->id)->count() + 1)
            : (self::where('doc_no', 'like', "SC-{$year}-{$monthRoman}-%")->count() + 1);
        $sequence = str_pad($countForCustomer, 3, '0', STR_PAD_LEFT);

        return $prefix . $sequence;
    }

    public static function defaultTermsConditions(): string
    {
        return "1. Spesifikasi, quantity, dan harga telah disepakati.\n" .
               "2. Perubahan setelah persetujuan dapat mempengaruhi biaya dan waktu produksi.\n" .
               "3. Produksi dimulai setelah dokumen ini disetujui.";
    }
}
