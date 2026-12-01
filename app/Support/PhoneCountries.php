<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Locale;

/**
 * International dialling codes customers pick at checkout, keyed by ISO 3166 country code.
 */
class PhoneCountries
{
    public const Default = 'TG';

    /**
     * Countries whose numbers keep their leading 0 after the country code.
     */
    public const KeepsLeadingZero = ['IT', 'SM', 'VA'];

    /**
     * @var array<string, string>
     */
    public const DialCodes = [
        'AF' => '93', 'AL' => '355', 'DZ' => '213', 'AD' => '376', 'AO' => '244', 'AG' => '1', 'AR' => '54', 'AM' => '374',
        'AU' => '61', 'AT' => '43', 'AZ' => '994', 'BS' => '1', 'BH' => '973', 'BD' => '880', 'BB' => '1', 'BY' => '375',
        'BE' => '32', 'BZ' => '501', 'BJ' => '229', 'BT' => '975', 'BO' => '591', 'BA' => '387', 'BW' => '267', 'BR' => '55',
        'BN' => '673', 'BG' => '359', 'BF' => '226', 'BI' => '257', 'KH' => '855', 'CM' => '237', 'CA' => '1', 'CV' => '238',
        'CF' => '236', 'TD' => '235', 'CL' => '56', 'CN' => '86', 'CO' => '57', 'KM' => '269', 'CG' => '242', 'CD' => '243',
        'CR' => '506', 'CI' => '225', 'HR' => '385', 'CU' => '53', 'CY' => '357', 'CZ' => '420', 'DK' => '45', 'DJ' => '253',
        'DM' => '1', 'DO' => '1', 'EC' => '593', 'EG' => '20', 'SV' => '503', 'GQ' => '240', 'ER' => '291', 'EE' => '372',
        'SZ' => '268', 'ET' => '251', 'FJ' => '679', 'FI' => '358', 'FR' => '33', 'GA' => '241', 'GM' => '220', 'GE' => '995',
        'DE' => '49', 'GH' => '233', 'GR' => '30', 'GD' => '1', 'GT' => '502', 'GN' => '224', 'GW' => '245', 'GY' => '592',
        'HT' => '509', 'HN' => '504', 'HK' => '852', 'HU' => '36', 'IS' => '354', 'IN' => '91', 'ID' => '62', 'IR' => '98',
        'IQ' => '964', 'IE' => '353', 'IL' => '972', 'IT' => '39', 'JM' => '1', 'JP' => '81', 'JO' => '962', 'KZ' => '7',
        'KE' => '254', 'KI' => '686', 'KW' => '965', 'KG' => '996', 'LA' => '856', 'LV' => '371', 'LB' => '961', 'LS' => '266',
        'LR' => '231', 'LY' => '218', 'LI' => '423', 'LT' => '370', 'LU' => '352', 'MO' => '853', 'MG' => '261', 'MW' => '265',
        'MY' => '60', 'MV' => '960', 'ML' => '223', 'MT' => '356', 'MH' => '692', 'MR' => '222', 'MU' => '230', 'MX' => '52',
        'FM' => '691', 'MD' => '373', 'MC' => '377', 'MN' => '976', 'ME' => '382', 'MA' => '212', 'MZ' => '258', 'MM' => '95',
        'NA' => '264', 'NR' => '674', 'NP' => '977', 'NL' => '31', 'NZ' => '64', 'NI' => '505', 'NE' => '227', 'NG' => '234',
        'KP' => '850', 'MK' => '389', 'NO' => '47', 'OM' => '968', 'PK' => '92', 'PW' => '680', 'PS' => '970', 'PA' => '507',
        'PG' => '675', 'PY' => '595', 'PE' => '51', 'PH' => '63', 'PL' => '48', 'PT' => '351', 'PR' => '1', 'QA' => '974',
        'RE' => '262', 'RO' => '40', 'RU' => '7', 'RW' => '250', 'KN' => '1', 'LC' => '1', 'VC' => '1', 'WS' => '685',
        'SM' => '378', 'ST' => '239', 'SA' => '966', 'SN' => '221', 'RS' => '381', 'SC' => '248', 'SL' => '232', 'SG' => '65',
        'SK' => '421', 'SI' => '386', 'SB' => '677', 'SO' => '252', 'ZA' => '27', 'KR' => '82', 'SS' => '211', 'ES' => '34',
        'LK' => '94', 'SD' => '249', 'SR' => '597', 'SE' => '46', 'CH' => '41', 'SY' => '963', 'TW' => '886', 'TJ' => '992',
        'TZ' => '255', 'TH' => '66', 'TL' => '670', 'TG' => '228', 'TO' => '676', 'TT' => '1', 'TN' => '216', 'TR' => '90',
        'TM' => '993', 'TV' => '688', 'UG' => '256', 'UA' => '380', 'AE' => '971', 'GB' => '44', 'US' => '1', 'UY' => '598',
        'UZ' => '998', 'VU' => '678', 'VA' => '39', 'VE' => '58', 'VN' => '84', 'YE' => '967', 'ZM' => '260', 'ZW' => '263',
    ];

    public static function exists(string $countryCode): bool
    {
        return array_key_exists($countryCode, self::DialCodes);
    }

    public static function dialCode(string $countryCode): string
    {
        return '+'.(self::DialCodes[$countryCode] ?? self::DialCodes[self::Default]);
    }

    /**
     * Every country with its name in the current language, Togo first, then alphabetical.
     *
     * @return Collection<string, array{name: string, dial: string, flag: string}>
     */
    public static function options(?string $locale = null): Collection
    {
        $locale ??= app()->getLocale();

        return collect(self::DialCodes)
            ->map(fn (string $dial, string $code) => [
                'name' => Locale::getDisplayRegion('-'.$code, $locale) ?: $code,
                'dial' => '+'.$dial,
                'flag' => self::flag($code),
            ])
            ->sortBy(fn (array $country, string $code) => ($code === self::Default ? '0' : '1').iconv('UTF-8', 'ASCII//TRANSLIT', $country['name']));
    }

    /**
     * The full international number, such as "+228 90123456", from a country and the number typed after the code.
     */
    public static function format(string $countryCode, string $number): string
    {
        $countryCode = self::countryOf($countryCode, $number);
        $dial = self::DialCodes[$countryCode] ?? self::DialCodes[self::Default];

        return '+'.$dial.' '.self::localDigits($countryCode, $number);
    }

    /**
     * The country a number belongs to: the chosen one, unless the customer typed a full
     * international number (starting with + or 00) with a different code.
     */
    public static function countryOf(string $countryCode, string $number): string
    {
        $countryCode = self::exists($countryCode) ? $countryCode : self::Default;
        $international = self::internationalDigits($number);

        if ($international === null || str_starts_with($international, self::DialCodes[$countryCode])) {
            return $countryCode;
        }

        $matches = collect(self::DialCodes)->filter(fn (string $dial) => str_starts_with($international, $dial));

        return $matches->isEmpty() ? $countryCode : $matches->sortByDesc(fn (string $dial) => strlen($dial))->keys()->first();
    }

    /**
     * The number without its country code, digits only.
     */
    public static function localDigits(string $countryCode, string $number): string
    {
        $international = self::internationalDigits($number);
        $dial = self::DialCodes[$countryCode] ?? self::DialCodes[self::Default];

        $digits = $international !== null && str_starts_with($international, $dial)
            ? substr($international, strlen($dial))
            : preg_replace('/\D+/', '', $number) ?? '';

        // Most countries drop the leading 0 of a national number after the country code (024… becomes +233 24…).
        return in_array($countryCode, self::KeepsLeadingZero, true) ? $digits : ltrim($digits, '0');
    }

    private static function internationalDigits(string $number): ?string
    {
        $number = trim($number);
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        return match (true) {
            str_starts_with($number, '+') => $digits,
            str_starts_with($digits, '00') => substr($digits, 2),
            default => null,
        };
    }

    private static function flag(string $countryCode): string
    {
        return mb_chr(0x1F1E6 + ord($countryCode[0]) - 65).mb_chr(0x1F1E6 + ord($countryCode[1]) - 65);
    }
}
