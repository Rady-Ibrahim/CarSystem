<?php

namespace App\Domain\Analytics\Models;

use App\Domain\Listings\Models\Listing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'event_name',
        'user_id',
        'anonymous_id',
        'listing_id',
        'properties',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function label(): string
    {
        return match ($this->event_name) {
            'user_logged_out' => 'تسجيل خروج المستخدم',
            'user_otp_requested' => 'طلب رمز التحقق',
            'listing_sold' => 'بيع الإعلان',
            'listing_report_submitted' => 'إرسال بلاغ عن إعلان',
            'listing_draft_created' => 'إنشاء مسودة إعلان',
            'listing_submitted' => 'إرسال إعلان للمراجعة',
            'listing_renewed' => 'تجديد إعلان',
            'listing_expired' => 'انتهاء صلاحية إعلان',
            'listing_suspended' => 'تعليق إعلان',
            'listing_restored' => 'استعادة إعلان',
            'listing_approved' => 'اعتماد إعلان',
            'listing_rejected' => 'رفض إعلان',
            'listing_viewed' => 'عرض إعلان',
            'listing_favourited' => 'إضافة إعلان للمفضلة',
            'listing_unfavourited' => 'إزالة إعلان من المفضلة',
            'listing_contact_revealed' => 'كشف رقم البائع',
            'listing_contact_reveal_limit_hit' => 'تجاوز حد كشف أرقام البائعين',
            'search_performed' => 'إجراء بحث',
            'notification_opened' => 'فتح إشعار',
            'app_config_fetched' => 'جلب إعدادات التطبيق',
            default => 'حدث نظام',
        };
    }
}
