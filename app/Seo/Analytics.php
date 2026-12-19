<?php

namespace App\Seo;

use App\Models\Setting;
use Illuminate\Http\Request;

/**
 * Google Analytics 4 settings, as used by the front end.
 */
class Analytics
{
    public const MEASUREMENT_ID_PATTERN = '/^G-[A-Z0-9]{4,20}$/';

    public function __construct(private readonly Request $request) {}

    public function measurementId(): ?string
    {
        $id = Setting::get('ga4.measurement_id');

        return is_string($id) && preg_match(self::MEASUREMENT_ID_PATTERN, $id) ? $id : null;
    }

    /** Whether the tracking tag goes on this page view. */
    public function enabled(): bool
    {
        if (! $this->measurementId()) {
            return false;
        }

        // Staff browsing their own site would skew the numbers.
        if (Setting::get('ga4.exclude_signed_in', true) && $this->request->user()) {
            return false;
        }

        return true;
    }

    /**
     * Consent Mode v2: nothing is stored until the visitor accepts.
     * Required for visitors in the EU and EEA.
     */
    public function consentRequired(): bool
    {
        return (bool) Setting::get('ga4.consent_mode', true);
    }
}
