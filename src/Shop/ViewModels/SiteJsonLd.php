<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * schema.org Organization and WebSite data for the home page: who runs the
 * shop (name, address and contact from Settings › Seller, the Instagram
 * profile as `sameAs`) and the search box, so a search engine can offer it
 * in the result. The logo is the e-mail logo (a raster picture made for a
 * light ground) and the return policy comes from Settings › Shop. Empty
 * fields are left out.
 *
 * @internal
 */
final class SiteJsonLd
{
    /**
     * @param array<string, string|null> $seller     SellerSettings::all()
     * @param list<string>               $sameAs     the shop's profiles on other sites (absolute https URLs, others are dropped)
     * @param string                     $searchUrl  the search page, without a query
     * @param string                     $logo       an absolute http(s) URL of a raster logo, empty for none
     * @param string                     $country    the seller's ISO country (SellerSettings::homeCountry()), required for the return policy
     * @param int                        $returnDays days a customer may return goods, 0 for no policy
     *
     * @return list<string> the blocks, each encoded to be safe inside <script>; none while the shop has no name
     */
    public static function blocks(string $name, string $url, array $seller, array $sameAs, string $searchUrl, string $logo = '', int $returnDays = 0, string $country = ''): array
    {
        if (trim($name) === '') {
            return [];
        }

        return [
            json_encode(self::organization($name, $url, $seller, $sameAs, $logo, $returnDays, $country), ProductJsonLd::FLAGS),
            json_encode(self::website($name, $url, $searchUrl), ProductJsonLd::FLAGS),
        ];
    }

    /**
     * @param array<string, string|null> $seller
     * @param list<string>               $sameAs
     *
     * @return array<string, mixed>
     */
    public static function organization(string $name, string $url, array $seller, array $sameAs, string $logo = '', int $returnDays = 0, string $country = ''): array
    {
        $field = static fn (string $key): string => trim((string) ($seller[$key] ?? ''));

        $data = [
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => $name,
            'url'      => $url,
        ];

        if (preg_match('#\Ahttps?://[^\s"<>]+\z#i', $logo) === 1) {
            $data['logo'] = $logo;
        }

        if ($field('companyName') !== '' && $field('companyName') !== $name) {
            $data['legalName'] = $field('companyName');
        }

        $address = array_filter([
            'streetAddress'   => $field('street'),
            'addressLocality' => $field('city'),
            'postalCode'      => $field('zip'),
            'addressCountry'  => strtoupper($field('countryCode')),
        ], static fn (string $value): bool => $value !== '');

        if ($address !== []) {
            $data['address'] = ['@type' => 'PostalAddress', ...$address];
        }

        if ($field('email') !== '') {
            $data['email'] = $field('email');
        }

        if ($field('phone') !== '') {
            $data['telephone'] = $field('phone');
        }

        // Google requires the country, so without one there is no policy
        if ($returnDays > 0 && $country !== '') {
            $data['hasMerchantReturnPolicy'] = self::returnPolicy($returnDays, $country);
        }

        $profiles = array_values(array_filter($sameAs, static fn (string $profile): bool => str_starts_with(strtolower($profile), 'https://') && filter_var($profile, FILTER_VALIDATE_URL) !== false));

        if ($profiles !== []) {
            $data['sameAs'] = $profiles;
        }

        return $data;
    }

    /**
     * A finite return window of $days days in the seller's country.
     *
     * @return array<string, mixed>
     */
    public static function returnPolicy(int $days, string $country): array
    {
        return [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => $country,
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays'   => $days,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(string $name, string $url, string $searchUrl): array
    {
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'WebSite',
            'name'            => $name,
            'url'             => $url,
            'potentialAction' => [
                '@type'  => 'SearchAction',
                'target' => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $searchUrl . '?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }
}
