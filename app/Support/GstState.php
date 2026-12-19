<?php

namespace App\Support;

/** GST state codes: the first two digits of a GSTIN. */
class GstState
{
    public const CODES = [
        '01' => 'Jammu & Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra & Nagar Haveli and Daman & Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman & Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    /** The state's code, from the GSTIN or else the state's name. */
    public static function code(?string $gstin, ?string $state): ?string
    {
        $code = substr((string) $gstin, 0, 2);
        if (isset(self::CODES[$code])) {
            return $code;
        }
        $key = array_search(strtolower(trim((string) $state)), array_map('strtolower', self::CODES), true);

        return $key === false ? null : str_pad((string) $key, 2, '0', STR_PAD_LEFT);
    }

    /** "Uttar Pradesh, Code : 09" */
    public static function line(?string $gstin, ?string $state): ?string
    {
        $code = self::code($gstin, $state);
        $name = $state ?: ($code ? self::CODES[$code] : null);

        return $name ? $name.($code ? ", Code : $code" : '') : null;
    }
}
