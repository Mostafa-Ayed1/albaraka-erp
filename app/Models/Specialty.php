<?php

namespace App\Models;

use App\Casts\PercentCast;
use App\Support\Money;
use App\Support\SlugGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Specialty extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'icon',
        'description',
        'fee_range_label',
        'consultation_fee_piasters',
        'default_commission_percent',
        'fixed_doctor_fee_piasters',
        'is_active',
        'sort_order',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $specialty): void {
            if ($specialty->sort_order === null) {
                $specialty->sort_order = ((int) self::withTrashed()->max('sort_order')) + 1;
            }
        });

        static::saving(function (self $specialty): void {
            if (blank($specialty->slug)) {
                $specialty->slug = SlugGenerator::uniqueFor($specialty, (string) $specialty->name, 'specialty');
            }

            if (blank($specialty->icon) || ($specialty->isDirty('name') && ! $specialty->isDirty('icon'))) {
                $specialty->icon = self::resolveIcon((string) $specialty->name);
            }
        });
    }

    public static function resolveIcon(string $name): string
    {
        $normalized = mb_strtolower(trim($name));

        $map = [
            'طوارئ' => 'emergency',
            'إسعاف' => 'emergency',
            'emergency' => 'emergency',
            'أسنان' => 'dentistry',
            'اسنان' => 'dentistry',
            'dent' => 'dentistry',
            'أطفال' => 'child_care',
            'اطفال' => 'child_care',
            'حديثي الولادة' => 'child_care',
            'pediatric' => 'child_care',
            'نساء' => 'pregnant_woman',
            'توليد' => 'pregnant_woman',
            'حمل' => 'pregnant_woman',
            'obgyn' => 'pregnant_woman',
            'عظام' => 'orthopedics',
            'مفاصل' => 'orthopedics',
            'عمود فقري' => 'orthopedics',
            'ortho' => 'orthopedics',
            'جلدية' => 'dermatology',
            'تجميل' => 'dermatology',
            'بشرة' => 'dermatology',
            'derm' => 'dermatology',
            'قلب' => 'cardiology',
            'أوعية' => 'cardiology',
            'cardio' => 'cardiology',
            'رمد' => 'visibility',
            'عيون' => 'visibility',
            'eye' => 'visibility',
            'ophthalm' => 'visibility',
            'أنف' => 'hearing',
            'انف' => 'hearing',
            'أذن' => 'hearing',
            'اذن' => 'hearing',
            'حنجرة' => 'hearing',
            'ent' => 'hearing',
            'مخ' => 'neurology',
            'أعصاب' => 'neurology',
            'اعصاب' => 'neurology',
            'نفسي' => 'psychology',
            'neuro' => 'neurology',
            'psych' => 'psychology',
            'تحاليل' => 'biotech',
            'معمل' => 'biotech',
            'مختبر' => 'biotech',
            'lab' => 'biotech',
            'أشعة' => 'radiology',
            'اشعة' => 'radiology',
            'سونار' => 'radiology',
            'radiol' => 'radiology',
            'مسالك' => 'nephrology',
            'كلى' => 'nephrology',
            'urol' => 'nephrology',
            'صدر' => 'pulmonology',
            'تنفس' => 'pulmonology',
            'pulmon' => 'pulmonology',
            'جراحة' => 'surgical',
            'surg' => 'surgical',
            'علاج طبيعي' => 'physical_therapy',
            'physio' => 'physical_therapy',
            'تمريض' => 'medical_services',
            'nursing' => 'medical_services',
            'مستلزمات' => 'medical_services',
            'supplies' => 'medical_services',
            'خدمات' => 'medical_services',
            'تغذية' => 'nutrition',
            'باطنة' => 'stethoscope',
            'جهاز هضمي' => 'stethoscope',
            'كبد' => 'stethoscope',
        ];

        foreach ($map as $keyword => $icon) {
            if (str_contains($normalized, $keyword)) {
                return $icon;
            }
        }

        return 'stethoscope';
    }

    protected function casts(): array
    {
        return [
            'consultation_fee_piasters' => 'integer',
            'default_commission_percent' => PercentCast::class,
            'fixed_doctor_fee_piasters' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class);
    }

    public function availableDoctors(): HasMany
    {
        return $this->hasMany(Doctor::class)->where('is_available', true);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function workstations(): BelongsToMany
    {
        return $this->belongsToMany(Workstation::class, 'specialty_workstation')->withTimestamps();
    }

    public function effectiveFeeLabel(): ?string
    {
        if ($this->consultation_fee_piasters !== null) {
            return Money::format($this->consultation_fee_piasters);
        }

        return filled($this->fee_range_label) ? $this->fee_range_label : null;
    }

    private const PUBLIC_HIDDEN_SLUGS = [
        'nursing',
        'khdmat-aaam',
        'general-services',
        'astkbal',
        'reception',
        'ashaa',
        'radiology',
    ];

    private const PUBLIC_HIDDEN_NAME_FRAGMENTS = [
        'تمريض',
        'خدمات عامة',
        'خدمات عامه',
        'استقبال',
        'أشعة',
        'اشعة',
    ];

    public function scopePublicVisible(Builder $query): Builder
    {
        $query->where('is_active', true)
            ->whereNotIn('slug', self::PUBLIC_HIDDEN_SLUGS);

        foreach (self::PUBLIC_HIDDEN_NAME_FRAGMENTS as $fragment) {
            $query->where('name', 'not like', "%{$fragment}%");
        }

        return $query;
    }

    public function isPublicVisible(): bool
    {
        if (! $this->is_active || in_array($this->slug, self::PUBLIC_HIDDEN_SLUGS, true)) {
            return false;
        }

        $name = (string) $this->name;

        foreach (self::PUBLIC_HIDDEN_NAME_FRAGMENTS as $fragment) {
            if (str_contains($name, $fragment)) {
                return false;
            }
        }

        return true;
    }
}
