<?php
/**
 * Indicatifs téléphoniques (espace utilisateurs).
 */
class PfDialCodes
{
    /** @return list<array{iso:string,dial:string,name:string}> */
    public static function all(): array
    {
        return array(
            array('iso' => 'CD', 'dial' => '+243', 'name' => 'RD Congo'),
            array('iso' => 'CG', 'dial' => '+242', 'name' => 'Congo'),
            array('iso' => 'AO', 'dial' => '+244', 'name' => 'Angola'),
            array('iso' => 'RW', 'dial' => '+250', 'name' => 'Rwanda'),
            array('iso' => 'BI', 'dial' => '+257', 'name' => 'Burundi'),
            array('iso' => 'UG', 'dial' => '+256', 'name' => 'Ouganda'),
            array('iso' => 'KE', 'dial' => '+254', 'name' => 'Kenya'),
            array('iso' => 'TZ', 'dial' => '+255', 'name' => 'Tanzanie'),
            array('iso' => 'ZM', 'dial' => '+260', 'name' => 'Zambie'),
            array('iso' => 'ZW', 'dial' => '+263', 'name' => 'Zimbabwe'),
            array('iso' => 'ZA', 'dial' => '+27', 'name' => 'Afrique du Sud'),
            array('iso' => 'CM', 'dial' => '+237', 'name' => 'Cameroun'),
            array('iso' => 'GA', 'dial' => '+241', 'name' => 'Gabon'),
            array('iso' => 'CI', 'dial' => '+225', 'name' => 'Côte d’Ivoire'),
            array('iso' => 'SN', 'dial' => '+221', 'name' => 'Sénégal'),
            array('iso' => 'ML', 'dial' => '+223', 'name' => 'Mali'),
            array('iso' => 'BF', 'dial' => '+226', 'name' => 'Burkina Faso'),
            array('iso' => 'NE', 'dial' => '+227', 'name' => 'Niger'),
            array('iso' => 'NG', 'dial' => '+234', 'name' => 'Nigeria'),
            array('iso' => 'GH', 'dial' => '+233', 'name' => 'Ghana'),
            array('iso' => 'TG', 'dial' => '+228', 'name' => 'Togo'),
            array('iso' => 'BJ', 'dial' => '+229', 'name' => 'Bénin'),
            array('iso' => 'GN', 'dial' => '+224', 'name' => 'Guinée'),
            array('iso' => 'MA', 'dial' => '+212', 'name' => 'Maroc'),
            array('iso' => 'DZ', 'dial' => '+213', 'name' => 'Algérie'),
            array('iso' => 'TN', 'dial' => '+216', 'name' => 'Tunisie'),
            array('iso' => 'EG', 'dial' => '+20', 'name' => 'Égypte'),
            array('iso' => 'FR', 'dial' => '+33', 'name' => 'France'),
            array('iso' => 'BE', 'dial' => '+32', 'name' => 'Belgique'),
            array('iso' => 'CH', 'dial' => '+41', 'name' => 'Suisse'),
            array('iso' => 'CA', 'dial' => '+1', 'name' => 'Canada'),
            array('iso' => 'US', 'dial' => '+1', 'name' => 'États-Unis'),
            array('iso' => 'GB', 'dial' => '+44', 'name' => 'Royaume-Uni'),
            array('iso' => 'DE', 'dial' => '+49', 'name' => 'Allemagne'),
            array('iso' => 'IT', 'dial' => '+39', 'name' => 'Italie'),
            array('iso' => 'ES', 'dial' => '+34', 'name' => 'Espagne'),
            array('iso' => 'PT', 'dial' => '+351', 'name' => 'Portugal'),
            array('iso' => 'CN', 'dial' => '+86', 'name' => 'Chine'),
            array('iso' => 'IN', 'dial' => '+91', 'name' => 'Inde'),
            array('iso' => 'TR', 'dial' => '+90', 'name' => 'Turquie'),
            array('iso' => 'AE', 'dial' => '+971', 'name' => 'Émirats arabes unis'),
            array('iso' => 'SA', 'dial' => '+966', 'name' => 'Arabie saoudite'),
        );
    }
}
