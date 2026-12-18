<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'description',
        'is_dummy_value',
        'updated_by',
    ];

    protected $casts = [
        'value' => 'json',
        'is_dummy_value' => 'boolean',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    private static ?array $cachedSchoolProfile = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, mixed $value, ?int $userId = null, ?string $description = null): static
    {
        $record = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'description' => $description,
                'updated_by' => $userId,
            ]
        );

        static::clearSchoolProfileCache();

        return $record;
    }

    public static function clearSchoolProfileCache(): void
    {
        static::$cachedSchoolProfile = null;
    }

    /**
     * Ambil profil identitas sekolah aktif (nama, alamat, path & URL logo)
     * untuk digunakan secara konsisten di seluruh halaman EDUKARA.
     *
     * @return array{name: string, address: string, logo_path: string, logo_url: string}
     */
    public static function schoolProfile(): array
    {
        if (static::$cachedSchoolProfile !== null) {
            return static::$cachedSchoolProfile;
        }

        $defaults = [
            'name' => 'SMA Negeri Situraja',
            'address' => 'Jl. Kaum No. 14 Situraja, Sumedang 45371, Jawa Barat',
            'logo_path' => 'assets/images/logo-sma-situraja.png',
        ];

        $name = $defaults['name'];
        $address = $defaults['address'];
        $logoPath = $defaults['logo_path'];

        try {
            $rows = static::whereIn('key', ['school.name', 'school.address', 'school.logo_path'])
                ->get()
                ->keyBy('key');

            $name = static::unwrapText($rows->get('school.name')?->value, $defaults['name']);
            $address = static::unwrapText($rows->get('school.address')?->value, $defaults['address']);
            $candidateLogo = static::unwrapText($rows->get('school.logo_path')?->value, $defaults['logo_path']);

            if (is_file(public_path($candidateLogo))) {
                $logoPath = $candidateLogo;
            }
        } catch (\Throwable $e) {
            // Gunakan default aman saat database belum termigrasi (misal artisan CLI)
        }

        $fullLogoPath = public_path($logoPath);
        $version = is_file($fullLogoPath) ? (string) filemtime($fullLogoPath) : '1';

        static::$cachedSchoolProfile = [
            'name' => $name,
            'address' => $address,
            'logo_path' => $logoPath,
            'logo_url' => asset($logoPath) . '?v=' . $version,
        ];

        return static::$cachedSchoolProfile;
    }

    private static function unwrapText(mixed $value, string $default): string
    {
        if (is_string($value)) {
            $clean = trim($value, "\" \t\n\r\0\x0B");
            if ($clean !== '') {
                return $clean;
            }
        }

        return $default;
    }
}
