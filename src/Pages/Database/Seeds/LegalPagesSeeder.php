<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Database\Seeds;

use CodeIgniter\Database\Seeder;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Pages\Services\PageService;

/**
 * The legal pages a shop links from its footer and checkout, as
 * PLACEHOLDER drafts. The texts name no country, law or authority: they
 * follow what EU consumer law has in common and leave the rest in
 * [brackets] to fill in. They are not legal advice and must be replaced
 * with texts prepared for the shop before launch.
 *
 * The pages are written in every language the shop supports: the texts
 * exist in English only, so every other language gets the English text
 * to translate in the admin. A country pack brings texts in its own
 * language (see below).
 *
 * A country pack extends this seeder with texts for its law in pages()
 * and puts its class under the key `legalPages` of
 * IgniterShop\Core\Config\Install::$seeders, so `php spark app:init`
 * creates its pages instead of these.
 *
 * Safe to run repeatedly: a page whose code exists is left alone, so
 * edits made in the admin are never overwritten. Outside production the
 * pages are published, so the footer and checkout links work in
 * development; in production they stay drafts until the real texts are in.
 *
 *     php spark db:seed "IgniterShop\Pages\Database\Seeds\LegalPagesSeeder"
 */
class LegalPagesSeeder extends Seeder
{
    /**
     * The codes other domains look the pages up by; pages() returns one
     * page for each.
     *
     * @var list<string>
     */
    public const array CODES = ['terms', 'privacy', 'complaints', 'withdrawal', 'contact'];

    public function run(): void
    {
        $service = new PageService();
        $publish = ENVIRONMENT !== 'production';

        foreach ($this->pages() as $position => $page) {
            if ($this->db->table('pages')->where('code', $page['code'])->countAllResults() > 0) {
                continue;
            }

            $service->create([
                'code'           => $page['code'],
                'position'       => ($position + 1) * 10,
                'show_in_footer' => true,
                'is_published'   => $publish,
            ], $this->forEveryLocale($page['translations']));
        }
    }

    /**
     * The pages to create, in footer order: the code and, for each locale
     * that has its own text, the title, the slug and the body as plain
     * text. The English text is required: it stands in for every other
     * language the shop supports.
     *
     * @return list<array{code: string, translations: array<string, array<string, string>>}>
     */
    protected function pages(): array
    {
        $shop     = (string) setting('Shop.name');
        $enNotice = "[PLACEHOLDER – replace with the text prepared for the shop before launch. This is not legal advice.]\n\n";

        return [
            [
                'code'         => 'terms',
                'translations' => [
                    'en' => [
                        'title' => 'Terms and conditions',
                        'slug'  => 'terms-and-conditions',
                        'body'  => $enNotice . "1. Introduction\nThese terms govern the rights and obligations of the seller and the buyer when goods are sold through the " . $shop . " online shop. The seller's details are in the page footer.\n\n"
                            . "2. Orders and the contract\nThe contract of sale is concluded when an order with an obligation to pay is sent and the seller confirms it by e-mail.\n\n"
                            . "3. Prices and payment\nPrices, payment methods and their fees are shown in the order. [State the currency and whether prices include tax.]\n\n"
                            . "4. Delivery\nShipping methods and prices are shown in the order.\n\n"
                            . "5. Withdrawal and complaints\nSee the Withdrawal from the contract and Complaints policy pages.\n\n"
                            . "6. Alternative dispute resolution\nA consumer may turn to an alternative dispute resolution (ADR) entity under the national law implementing Directive 2013/11/EU on alternative dispute resolution for consumer disputes: [name the competent ADR entity].",
                    ],
                ],
            ],
            [
                'code'         => 'privacy',
                'translations' => [
                    'en' => [
                        'title' => 'Privacy policy',
                        'slug'  => 'privacy-policy',
                        'body'  => $enNotice . "Controller\nThe controller of personal data is the seller named in the page footer.\n\n"
                            . "Purpose and legal basis\nWe process personal data to fulfil orders (performance of a contract), to meet legal obligations (accounting) and, with your consent, to send newsletters.\n\n"
                            . "Retention\nOrder and invoice data is kept for the period required by law.\n\n"
                            . "Your rights\nYou have the right of access, rectification, erasure, restriction of processing, data portability, the right to object and the right to lodge a complaint with the supervisory authority: [name the data protection authority].",
                    ],
                ],
            ],
            [
                'code'         => 'complaints',
                'translations' => [
                    'en' => [
                        'title' => 'Complaints policy',
                        'slug'  => 'complaints-policy',
                        'body'  => $enNotice . "Liability for defects\nThe seller is liable for defects present on delivery that show within the legal guarantee period: [state the period].\n\n"
                            . "Making a complaint\nSend your complaint by e-mail or in writing to the seller's address in the page footer, with the order number and a description of the defect.\n\n"
                            . "Handling\nWe handle complaints without undue delay and within the time the law allows: [state the time limit].",
                    ],
                ],
            ],
            [
                'code'         => 'withdrawal',
                'translations' => [
                    'en' => [
                        'title' => 'Withdrawal from the contract',
                        'slug'  => 'withdrawal-from-the-contract',
                        'body'  => $enNotice . "Right of withdrawal\nYou have the right to withdraw from this contract within 14 days without giving any reason, counted from the day on which you, or a third party other than the carrier indicated by you, take possession of the goods.\n\n"
                            . "To exercise the right of withdrawal, inform us of your decision by an unequivocal statement, e.g. a letter or an e-mail. You may use the model withdrawal form below, but it is not obligatory.\n\n"
                            . "Effects of withdrawal\nWe will reimburse all payments received from you, including the costs of delivery (except supplementary costs of a delivery type other than the least expensive one), within 14 days of the day we are informed of your decision. We may withhold the reimbursement until we have received the goods back or you have supplied evidence of having sent them back.\n\n"
                            . "Model withdrawal form\n(complete and return this form only if you wish to withdraw from the contract)\n\n"
                            . "– To: [the seller's name, address and e-mail address]\n"
                            . "– I/We (*) hereby give notice that I/We (*) withdraw from my/our (*) contract of sale of the following goods (*)/for the provision of the following service (*),\n"
                            . "– Ordered on (*)/received on (*),\n"
                            . "– Name of consumer(s),\n"
                            . "– Address of consumer(s),\n"
                            . "– Signature of consumer(s) (only if this form is notified on paper),\n"
                            . "– Date\n\n"
                            . '(*) Delete as appropriate.',
                    ],
                ],
            ],
            [
                'code'         => 'contact',
                'translations' => [
                    'en' => [
                        'title' => 'Contact',
                        'slug'  => 'contact',
                        'body'  => $enNotice . "We are happy to help with orders, delivery and complaints. E-mail or call us using the details in the page footer.\n\n"
                            . 'Supervisory authority: [name the authority that supervises sales to consumers].',
                    ],
                ],
            ],
        ];
    }

    /**
     * The texts of a page for every language the shop supports, the
     * default one first; a language without its own text gets the English
     * one. Texts in languages the shop does not support are left out.
     *
     * @param array<string, array<string, string>> $translations locale => title, slug, body
     *
     * @return array<string, array<string, string>>
     */
    private function forEveryLocale(array $translations): array
    {
        $texts = [];

        foreach ([ShopLocales::default(), ...ShopLocales::prefixed()] as $locale) {
            $texts[$locale] = $translations[$locale] ?? $translations['en'];
        }

        return $texts;
    }
}
