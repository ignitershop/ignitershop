<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Look of the admin: name, logo and primary colour. Read the values with
 * setting('Admin.<property>'), so an installation can override them without
 * touching code, in either of two ways:
 *
 * - `.env`: `admin.primaryColor = '#d4a574'` (and `admin.name`, `admin.logo`);
 * - the settings table: `setting('Admin.primaryColor', '#d4a574')`.
 */
class Admin extends BaseConfig
{
    /**
     * Name in the sidebar and the browser title. Empty: the sidebar shows
     * the IgniterShop logo (unless a logo is set) and the browser title the
     * shop's name (Shop.name), else the seller's company name
     * (Seller.companyName).
     */
    public string $name = '';

    /**
     * Logo in the sidebar instead of the name, a path relative to public/,
     * e.g. 'assets/brand/admin-logo.svg'. The sidebar is light in the light
     * theme and dark in the dark one, so the logo must read on both, unless
     * $logoDark is set. Empty: the name as text, else the IgniterShop logo.
     */
    public string $logo = '';

    /**
     * Optional logo for the dark theme, a path relative to public/. The
     * sidebar shows it instead of $logo in the dark theme; empty: $logo is
     * shown in both themes. Has no effect without $logo.
     */
    public string $logoDark = '';

    /**
     * Primary colour (buttons, links, checked controls, the active menu
     * entry) as #rrggbb; the default is the IgniterShop electric blue. The
     * text colour on it is picked automatically for contrast.
     */
    public string $primaryColor = '#2e5bff';
}
