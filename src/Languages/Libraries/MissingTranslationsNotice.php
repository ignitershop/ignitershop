<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Libraries;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Data\DashboardNotice;
use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Languages\Data\MissingTranslations;
use IgniterShop\Languages\Services\TranslationCoverage;

/**
 * A dashboard notice per enabled language that still lacks translations,
 * for staff who may change the settings.
 */
class MissingTranslationsNotice implements DashboardNoticeProviderInterface
{
    public function __construct(private readonly TranslationCoverage $coverage = new TranslationCoverage())
    {
    }

    public function notices(User $user): array
    {
        if (! $user->can('admin.settings')) {
            return [];
        }

        $notices = [];

        foreach ($this->coverage->enabled() as $locale => $missing) {
            if ($missing === []) {
                continue;
            }

            $notices[] = new DashboardNotice(
                lang('Languages.notice.title', [LanguageNames::name($locale)]),
                lang('Languages.notice.text', [implode(', ', array_map(
                    static fn (MissingTranslations $item): string => $item->label . ': ' . $item->count,
                    $missing,
                ))]),
                url_to('admin-languages'),
                lang('Languages.notice.action'),
                DashboardNotice::WARNING,
                'language',
            );
        }

        return $notices;
    }
}
