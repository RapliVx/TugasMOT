<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;

class BrandingApiController extends BaseApiController
{
    public const DEFAULT_NAME    = 'TugasMOT';
    public const DEFAULT_TAGLINE = 'Catat laporan tugas yang selesai dikerjakan dan pantau status verifikasinya.';

    public function index(): ResponseInterface
    {
        $settings = new SettingModel();
        $name = trim($settings->getValue('brand_name', ''));
        $tagline = trim($settings->getValue('brand_tagline', ''));

        return $this->jsonOk([
            'name'        => $name !== '' ? $name : self::DEFAULT_NAME,
            'tagline'     => $tagline !== '' ? $tagline : self::DEFAULT_TAGLINE,
            'institution' => $settings->getValue('brand_institution', ''),
        ]);
    }

    public function update(): ResponseInterface
    {
        $name = trim((string) $this->inputValue('name', ''));
        $tagline = trim((string) $this->inputValue('tagline', ''));
        $institution = trim((string) $this->inputValue('institution', ''));

        if ($name !== '' && mb_strlen($name) > 60) {
            return $this->jsonError('Nama aplikasi maksimal 60 karakter.', 422);
        }
        if ($tagline !== '' && mb_strlen($tagline) > 200) {
            return $this->jsonError('Tagline maksimal 200 karakter.', 422);
        }
        if ($institution !== '' && mb_strlen($institution) > 120) {
            return $this->jsonError('Nama instansi maksimal 120 karakter.', 422);
        }

        $settings = new SettingModel();
        $settings->setValue('brand_name', $name);
        $settings->setValue('brand_tagline', $tagline);
        $settings->setValue('brand_institution', $institution);

        return $this->jsonOk([
            'message' => 'Branding aplikasi berhasil disimpan.',
            'branding' => [
                'name'        => $name !== '' ? $name : self::DEFAULT_NAME,
                'tagline'     => $tagline !== '' ? $tagline : self::DEFAULT_TAGLINE,
                'institution' => $institution,
            ],
        ]);
    }
}
