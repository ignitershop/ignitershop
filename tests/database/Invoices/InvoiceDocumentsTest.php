<?php

declare(strict_types=1);

namespace Tests\Database\Invoices;

use CodeIgniter\I18n\Time;
use DOMDocument;
use DOMNode;
use DOMXPath;
use IgniterShop\Core\Libraries\CountryNames;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Exceptions\InvoiceException;
use IgniterShop\Invoices\Libraries\InvoicePdf;
use IgniterShop\Invoices\Libraries\UblInvoiceExporter;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceDocuments;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Settings\Validation\SettingsRules;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Invoices\MinimalXmlExporter;
use Tests\Support\Payments\FakePaymentQrProvider;

/**
 * The PDF and the UBL e-invoice, both from the snapshot.
 *
 * @internal
 */
final class InvoiceDocumentsTest extends DatabaseTestCase
{
    use CartFixtures;
    use InvoiceFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // Numbers in the form the assertions spell out, with or without a country pack
        config(InvoicesConfig::class)->numberPrefixes = ['invoice' => 'F', 'credit_note' => 'D'];

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useTemporaryInvoiceStorage();
    }

    protected function tearDown(): void
    {
        $this->forgetSeller();
        $this->restoreInvoiceStorage();

        parent::tearDown();
    }

    public function testTheHtmlShowsTheMandatoryFieldsWithVat(): void
    {
        $this->vatPayerSeller();
        $this->setSeller(['invoiceFooter' => 'Registered in the Demo Trade Register, entry 123/L', 'tradeRegisterText' => 'Trade licence No. 123-45678']);
        $invoice = $this->invoice(['companyName' => 'Buyer Ltd', 'companyId' => '87654321', 'taxId' => '2021111111', 'vatId' => 'SK2021111111']);
        $this->assertSame('Trade licence No. 123-45678', $invoice->data['seller']['trade_register']);

        $html = (new InvoicePdf())->html($invoice);

        $label = static fn (string $key, string $value): string => lang('Invoices.pdf.' . $key) . ': ' . $value;

        foreach ([
            lang('Invoices.pdf.invoiceTitle', [$invoice->number]),
            'Demo Ltd', $label('company_id', '12345678'), $label('tax_id', '2020123456'), $label('vat_id', 'SK2020123456'),
            'Buyer Ltd', $label('company_id', '87654321'), $label('vat_id', 'SK2021111111'),
            lang('Invoices.pdf.issueDate'), lang('Invoices.pdf.taxPointDate'), lang('Invoices.pdf.dueDate'),
            lang('Invoices.pdf.paymentReference'), (string) setting('Seller.iban'),
            'Produkt A-1', lang('Invoices.pdf.unitPriceNet'), "23\u{00A0}%", lang('Invoices.pdf.totalNet'), lang('Payments.seed.bankTransfer.name'),
            'Registered in the Demo Trade Register', 'Trade licence No. 123-45678',
        ] as $expected) {
            $this->assertStringContainsString(esc($expected), $html, $expected);
        }

        $this->assertStringContainsString('data-vat-breakdown', $html);
        $this->assertStringNotContainsString('data-not-vat-payer', $html);
    }

    public function testTheHtmlShowsCountryNamesAndPlainVatRates(): void
    {
        $this->vatPayerSeller();
        $invoice = $this->invoice();

        $html = (new InvoicePdf())->html($invoice);

        $this->assertStringContainsString(CountryNames::name((string) $invoice->data['buyer']['country_code'], $invoice->locale()), $html);
        $this->assertStringNotContainsString('>SK<', preg_replace('/\s+/', '', $html) ?? '');
        $this->assertStringNotContainsString('23.00', $html);
    }

    public function testTheEmailLogoIsEmbeddedAsADataUri(): void
    {
        $file = FCPATH . 'invoice-pdf-test-logo.svg';
        file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');
        $mail     = config(Mail::class);
        $previous = $mail->emailLogo;

        try {
            $mail->emailLogo = '/invoice-pdf-test-logo.svg';
            $invoice         = $this->invoice();
            $html            = (new InvoicePdf())->html($invoice);

            $this->assertStringContainsString('data-logo', $html);
            $this->assertStringContainsString('data:image/svg+xml;base64,', $html);

            // The storefront logo is not the invoice's: with no e-mail logo the supplier's name stands in
            $mail->emailLogo = '';
            setting('Shop.logo', 'invoice-pdf-test-logo.svg');
            $this->assertStringNotContainsString('data-logo', (new InvoicePdf())->html($invoice));
        } finally {
            @unlink($file);
            $mail->emailLogo = $previous;
            setting()->forget('Shop.logo');
        }
    }

    public function testThePdfThemeFollowsTheEmailThemeUnlessSet(): void
    {
        $mail     = config(Mail::class);
        $invoices = config(InvoicesConfig::class);
        $before   = [$mail->emailAccentColor, $mail->emailTextColor, $mail->emailLogoWidth];
        $defaults = new InvoicesConfig();

        try {
            $mail->emailAccentColor = '#336699';
            $mail->emailTextColor   = '#112233';
            $mail->emailLogoWidth   = 200;

            $theme = $invoices->pdfTheme();
            $this->assertSame('#336699', $theme['accent']);
            $this->assertSame('#112233', $theme['text']);
            $this->assertSame(200, $theme['logoWidth']);
            $this->assertSame('DejaVu Sans', $theme['pdfFont']);

            $invoices->pdfAccentColor = '#aa5500';
            $invoices->pdfPanelColor  = 'red';
            $invoices->pdfHeadingFont = 'Poiret One';
            $invoices->pdfFont        = "x'; evil";
            $invoices->pdfLogoWidth   = 90;

            $theme = $invoices->pdfTheme();
            $this->assertSame('#aa5500', $theme['accent']);
            $this->assertSame($mail->emailTheme()['card'], $theme['panel']);
            $this->assertSame('Poiret One', $theme['pdfHeadingFont']);
            $this->assertSame('DejaVu Sans', $theme['pdfFont']);
            $this->assertSame(90, $theme['logoWidth']);

            $html = (new InvoicePdf())->html($this->invoice());
            $this->assertStringContainsString('#aa5500', $html);
            $this->assertStringContainsString("'Poiret One', 'DejaVu Sans'", $html);
        } finally {
            [$mail->emailAccentColor, $mail->emailTextColor, $mail->emailLogoWidth] = $before;

            foreach (['pdfAccentColor', 'pdfPanelColor', 'pdfHeadingFont', 'pdfFont', 'pdfLogoWidth'] as $property) {
                $invoices->{$property} = $defaults->{$property};
            }
        }
    }

    public function testThePdfThemeKeepsTheKeysAnOverriddenViewReads(): void
    {
        $invoices                 = config(InvoicesConfig::class);
        $invoices->pdfAccentColor = '#aa5500';
        $invoices->pdfPanelColor  = '#eeeeee';

        try {
            $theme = $invoices->pdfTheme();

            // The e-mail keys keep their e-mail meaning; button and card are aliases of accent and panel
            foreach (['background', 'card', 'border', 'text', 'muted', 'bar', 'button', 'buttonText', 'font', 'headingFont', 'logo', 'logoWidth'] as $key) {
                $this->assertArrayHasKey($key, $theme, $key);
            }

            $this->assertSame('#aa5500', $theme['button']);
            $this->assertSame('#eeeeee', $theme['card']);
            $this->assertSame(config(Mail::class)->emailTheme()['font'], $theme['font']);

            // An override written against the old keys still renders
            $view = sys_get_temp_dir() . '/invoice-old-theme-' . uniqid() . '.php';
            file_put_contents($view, '<?php foreach (["button", "card", "text", "muted", "border", "logoWidth", "font", "headingFont", "logo"] as $key) { echo $theme[$key], "|"; }');

            try {
                ob_start();
                include $view;
                $this->assertStringContainsString('#aa5500|#eeeeee|', (string) ob_get_clean());
            } finally {
                @unlink($view);
            }
        } finally {
            $defaults                 = new InvoicesConfig();
            $invoices->pdfAccentColor = $defaults->pdfAccentColor;
            $invoices->pdfPanelColor  = $defaults->pdfPanelColor;
        }
    }

    public function testThePdfHasPageNumbersAndRegistersTheConfiguredFonts(): void
    {
        $invoices = config(InvoicesConfig::class);
        $before   = [$invoices->pdfFontFiles, $invoices->pdfFont];
        $fontDir  = sys_get_temp_dir() . '/invoice-fonts-' . uniqid();
        $sources  = sys_get_temp_dir() . '/invoice-font-src-' . uniqid();
        $broad    = WRITEPATH . 'invoice-test-' . uniqid() . '.ttf';
        $font     = $sources . '/Face.ttf';

        mkdir($sources);

        // Outside dompdf's own chroot, so the font only loads when the chroot is widened for it
        copy(ROOTPATH . 'vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf', $font);
        copy($font, $broad);

        try {
            $invoices->pdfFontFiles = [
                ['family' => 'Invoice Test Face', 'weight' => 'normal', 'style' => 'normal', 'path' => $font],
                ['family' => 'Missing Face', 'weight' => 'normal', 'style' => 'normal', 'path' => '/nonexistent.ttf'],
                // A font file straight in writable/ would open the whole folder to dompdf
                ['family' => 'Broad Face', 'weight' => 'normal', 'style' => 'normal', 'path' => $broad],
                ['family' => 'Not A Font', 'weight' => 'normal', 'style' => 'normal', 'path' => ROOTPATH . 'composer.json'],
            ];
            $invoices->pdfFont = 'Invoice Test Face';

            $invoice = $this->invoice();
            $pdf     = (new InvoicePdf($fontDir))->render($invoice);

            $this->assertStringStartsWith('%PDF', $pdf);
            $installed = (string) file_get_contents($fontDir . '/installed-fonts.json');
            $this->assertStringContainsString('invoice test face', $installed);

            foreach (['missing face', 'broad face', 'not a font'] as $rejected) {
                $this->assertStringNotContainsString($rejected, $installed, $rejected);
            }

            // A core font writes its text as plain strings, so the page label can be read from an uncompressed file
            $invoices->pdfFontFiles = [];
            $invoices->pdfFont      = 'Helvetica';
            $plain                  = (new InvoicePdf($fontDir))->render($invoice, false);

            $this->assertStringContainsString('(' . lang('Invoices.pdf.page', [1, 1]) . ')', $plain);

            // Enough lines for a second page
            $data          = $invoice->data;
            $data['lines'] = array_merge(...array_fill(0, 7, $data['lines']));
            $invoice->data = $data;
            $plain         = (new InvoicePdf($fontDir))->render($invoice, false);

            $this->assertStringContainsString('(' . lang('Invoices.pdf.page', [2, 2]) . ')', $plain);
        } finally {
            [$invoices->pdfFontFiles, $invoices->pdfFont] = $before;

            foreach (array_merge(glob($fontDir . '/*') ?: [], [$font, $broad]) as $file) {
                @unlink($file);
            }

            @rmdir($fontDir);
            @rmdir($sources);
        }
    }

    public function testTheHeaderIsRepeatedOnEveryPage(): void
    {
        $invoices = config(InvoicesConfig::class);
        $before   = $invoices->pdfFont;
        $invoice  = $this->invoice();

        try {
            $this->assertStringContainsString('data-page-header', (new InvoicePdf())->html($invoice));

            // A core font writes its text as plain strings; enough lines for a second page
            $invoices->pdfFont = 'Helvetica';
            $data              = $invoice->data;
            $data['lines']     = array_merge(...array_fill(0, 7, $data['lines']));
            $invoice->data     = $data;
            $plain             = (new InvoicePdf())->render($invoice, false);
            $title             = lang('Invoices.pdf.invoiceTitle', [$invoice->number], $invoice->locale());

            $this->assertGreaterThanOrEqual(2, substr_count($plain, '(' . $title . ')'));
        } finally {
            $invoices->pdfFont = $before;
        }
    }

    public function testAnOrderItemsPersonalisationIsSnapshottedAndPrinted(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->db->table('order_items')->where('order_id', $order->id)->update(['personalization' => "Anna\nBest wishes"]);

        $invoice = (new InvoiceService())->issueForOrder($order);

        $this->assertSame("Anna\nBest wishes", $invoice->data['lines'][0]['personalization']);
        $this->assertStringContainsString("Anna<br />\nBest wishes", (new InvoicePdf())->html($invoice));

        // A snapshot issued before the key existed prints no personalisation
        $old  = $invoice;
        $data = $old->data;

        foreach ($data['lines'] as &$line) {
            unset($line['personalization']);
        }

        unset($line);
        $old->data = $data;

        $this->assertStringNotContainsString('data-personalization', (new InvoicePdf())->html($old));
    }

    public function testACreditNoteWithALongSupplierNameKeepsTheHeaderInItsBand(): void
    {
        // Rendered to PNG and checked by eye for English and Slovak with a wide heading font: the title stays on one line, the order line within the band
        $invoices = config(InvoicesConfig::class);
        $before   = $invoices->pdfHeadingFont;
        $invoice  = $this->invoice(['locale' => Locales::second()]);

        try {
            $invoices->pdfHeadingFont  = 'Courier';
            $credit                    = (new InvoiceService())->creditNote($invoice, 'Returned');
            $data                      = $credit->data;
            $data['seller']['company'] = str_repeat('Extraordinarily Long Company Name ', 6) . 's.r.o.';
            $credit->data              = $data;
            $html                      = (new InvoicePdf())->html($credit);

            $this->assertStringContainsString('white-space: nowrap', $html);
            $this->assertStringContainsString(esc(lang('Invoices.pdf.creditNoteTitle', [$credit->number], Locales::second())), $html);
            $this->assertStringStartsWith('%PDF', (new InvoicePdf())->render($credit));
        } finally {
            $invoices->pdfHeadingFont = $before;
        }
    }

    public function testNoLogoFromAnAddressAMissingOversizedOrLinkedOutFile(): void
    {
        $big     = FCPATH . 'invoice-pdf-test-big.svg';
        $link    = FCPATH . 'invoice-pdf-test-link.svg';
        $outside = WRITEPATH . 'invoice-pdf-test-outside.svg';
        $svg     = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';
        file_put_contents($big, $svg . str_repeat(' ', 1_048_577));
        file_put_contents($outside, $svg);
        symlink($outside, $link);
        $mail     = config(Mail::class);
        $previous = $mail->emailLogo;

        try {
            foreach (['https://example.com/logo.png', '//example.com/logo.png', '/missing-logo.png', '/invoice-pdf-test-big.svg', '/invoice-pdf-test-link.svg', '/../writable/invoice-pdf-test-outside.svg'] as $logo) {
                $mail->emailLogo = $logo;
                $this->assertNull((new InvoicePdf())->logo(), $logo);
            }
        } finally {
            @unlink($link);
            @unlink($big);
            @unlink($outside);
            $mail->emailLogo = $previous;
        }
    }

    public function testTheHtmlOfANonVatPayerShowsNoVat(): void
    {
        $this->setSeller(['companyId' => '12345678']);
        $invoice = $this->invoice();

        $html = (new InvoicePdf())->html($invoice);

        $this->assertStringContainsString(esc(lang('Invoices.pdf.notVatPayer')), $html);
        $this->assertStringContainsString(esc(lang('Invoices.pdf.company_id') . ': 12345678'), $html);
        $this->assertStringNotContainsString('data-vat-breakdown', $html);
        $this->assertStringNotContainsString(esc(lang('Invoices.pdf.totalVat')), $html);
        $this->assertStringNotContainsString(esc(lang('Invoices.pdf.vatRate')), $html);
    }

    public function testTheHtmlIsInTheOrderLanguage(): void
    {
        $invoice = $this->invoice(['locale' => Locales::second()]);

        $html = (new InvoicePdf())->html($invoice);

        $this->assertStringContainsString(esc(lang('Invoices.pdf.invoiceTitle', [$invoice->number], Locales::second())), $html);
        $this->assertStringContainsString(esc(lang('Invoices.pdf.notVatPayer', [], Locales::second())), $html);
        $this->assertSame(Locales::default(), service('language')->getLocale());
    }

    public function testAnUnpaidBankTransferInvoiceCarriesAPaymentQr(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('ext-gd is not loaded.');
        }

        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $this->vatPayerSeller();
        $invoice = $this->invoice();
        $pdf     = new InvoicePdf();

        $this->assertFalse($invoice->data['payment']['paid']);

        $qr = $pdf->paymentQr($invoice);
        $this->assertInstanceOf(PaymentQr::class, $qr);
        $this->assertSame(implode('|', [
            'FAKEQR',
            SettingsRules::compact((string) setting('Seller.iban')),
            (string) preg_replace('/\s+/', '', (string) $invoice->data['payment']['bic']),
            (string) $invoice->data['totals']['payable'],
            'EUR',
            $invoice->data['payment']['reference'],
            $invoice->data['seller']['name'],
            lang('Invoices.pdf.paymentQrNote', [$invoice->number]),
        ]), $qr->payload);

        $html = $pdf->html($invoice);
        $this->assertStringContainsString('data-payment-qr', $html);
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertStringContainsString('alt="Fake payment QR label (' . Locales::default() . ')"', $html);
        $this->assertStringContainsString('Scan the fake payment QR (' . Locales::default() . ')', $html);
        $this->assertStringContainsString('/Subtype /Image', $pdf->render($invoice));
    }

    public function testWithoutAProviderAnInvoiceHasNoQr(): void
    {
        config(Payments::class)->qrProviders = [];
        $this->vatPayerSeller();
        $invoice = $this->invoice();
        $pdf     = new InvoicePdf();

        $this->assertNotInstanceOf(PaymentQr::class, $pdf->paymentQr($invoice));

        $html = $pdf->html($invoice);
        $this->assertStringContainsString((string) setting('Seller.iban'), $html);
        $this->assertStringNotContainsString('data-payment-qr', $html);
        $this->assertStringNotContainsString('data:image/png', $html);
        $this->assertStringNotContainsString('/Subtype /Image', $pdf->render($invoice));
    }

    public function testNoQrOnPaidInvoicesCreditNotesOrOtherMethods(): void
    {
        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $this->vatPayerSeller();
        $invoice = $this->invoice();
        $pdf     = new InvoicePdf();

        $this->assertInstanceOf(PaymentQr::class, $pdf->paymentQr($invoice));

        $paid                    = clone $invoice;
        $data                    = $invoice->data;
        $data['payment']['paid'] = true;
        $paid->data              = $data;
        $this->assertNotInstanceOf(PaymentQr::class, $pdf->paymentQr($paid));
        $this->assertStringNotContainsString('data-payment-qr', $pdf->html($paid));

        $cash                           = clone $invoice;
        $data                           = $invoice->data;
        $data['payment']['method_code'] = 'cash_on_delivery';
        $cash->data                     = $data;
        $this->assertNotInstanceOf(PaymentQr::class, $pdf->paymentQr($cash));

        $creditNote = (new InvoiceService())->creditNote($invoice, 'Returned');
        $this->assertNotInstanceOf(PaymentQr::class, $pdf->paymentQr($creditNote));
        $this->assertStringNotContainsString('data-payment-qr', $pdf->html($creditNote));

        config(InvoicesConfig::class)->paymentQrMethods = [];
        $turnedOff                                      = (new InvoicePdf())->paymentQr($invoice);
        $this->assertNotInstanceOf(PaymentQr::class, $turnedOff);
    }

    public function testThePdfIsRenderedOnceAndStored(): void
    {
        $this->vatPayerSeller();
        $invoice   = $this->invoice();
        $documents = new InvoiceDocuments();

        $path = $documents->pdf($invoice);

        $this->assertFileExists($path);
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($path, false, null, 0, 5));
        $this->assertGreaterThan(1000, filesize($path));
        $this->assertStringStartsWith(config(InvoicesConfig::class)->storagePath, $path);

        $stored = model(InvoiceModel::class, false)->find($invoice->id);
        $this->assertInstanceOf(Invoice::class, $stored);
        $this->assertSame(date('Y') . '/' . $invoice->number . '.pdf', $stored->pdf_path);
        $this->assertSame($path, $documents->pdf($stored));
    }

    public function testWithoutAnEndpointSchemeTheUblInvoiceHasNoEndpointId(): void
    {
        $this->assertSame('', get_class_vars(InvoicesConfig::class)['endpointScheme']);

        $config                 = new InvoicesConfig();
        $config->endpointScheme = '';

        $this->vatPayerSeller();
        $xpath = $this->xpath((new UblInvoiceExporter($config))->export($this->invoice(['taxId' => '2021111111'], '2027-02-01')));

        $this->assertSame(0, $xpath->query('//cbc:EndpointID')?->length);
        $this->assertSame('SK2020123456', $this->value($xpath, "//cac:AccountingSupplierParty//cac:PartyTaxScheme[cac:TaxScheme/cbc:ID='VAT']/cbc:CompanyID"));
    }

    public function testUblInvoice(): void
    {
        // The scheme of the endpoint ids depends on the country: pinned here.
        $config                 = new InvoicesConfig();
        $config->endpointScheme = '9950';

        $this->vatPayerSeller();
        $invoice = $this->invoice(['companyName' => 'Buyer Ltd', 'companyId' => '87654321', 'taxId' => '2021111111', 'vatId' => 'SK2021111111'], '2027-02-01');
        $xpath   = $this->xpath((new UblInvoiceExporter($config))->export($invoice));
        $data    = $invoice->data;

        $this->assertSame('Invoice', $xpath->document->documentElement?->localName);
        $this->assertSame(UblInvoiceExporter::CUSTOMIZATION_ID, $this->value($xpath, '/inv:Invoice/cbc:CustomizationID'));
        $this->assertSame(UblInvoiceExporter::PROFILE_ID, $this->value($xpath, '/inv:Invoice/cbc:ProfileID'));
        $this->assertSame($invoice->number, $this->value($xpath, '/inv:Invoice/cbc:ID'));
        $this->assertSame('380', $this->value($xpath, '/inv:Invoice/cbc:InvoiceTypeCode'));
        $this->assertSame('2027-02-01', $this->value($xpath, '/inv:Invoice/cbc:IssueDate'));
        $this->assertSame('2027-02-01', $this->value($xpath, '/inv:Invoice/cbc:TaxPointDate'));
        $this->assertSame('EUR', $this->value($xpath, '/inv:Invoice/cbc:DocumentCurrencyCode'));
        $this->assertSame('SK2020123456', $this->value($xpath, '//cac:AccountingSupplierParty/cac:Party/cbc:EndpointID'));
        $this->assertSame('9950', $this->value($xpath, '//cac:AccountingSupplierParty/cac:Party/cbc:EndpointID/@schemeID'));
        $this->assertSame('Demo Ltd', $this->value($xpath, '//cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:RegistrationName'));
        $this->assertSame('12345678', $this->value($xpath, '//cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:CompanyID'));
        $this->assertSame('2020123456', $this->value($xpath, "//cac:AccountingSupplierParty//cac:PartyTaxScheme[cac:TaxScheme/cbc:ID='TAX']/cbc:CompanyID"));
        $this->assertSame('SK', $this->value($xpath, '//cac:AccountingSupplierParty//cac:Country/cbc:IdentificationCode'));
        $this->assertSame('Buyer Ltd', $this->value($xpath, '//cac:AccountingCustomerParty//cac:PartyLegalEntity/cbc:RegistrationName'));
        $this->assertSame('SK2021111111', $this->value($xpath, "//cac:AccountingCustomerParty//cac:PartyTaxScheme[cac:TaxScheme/cbc:ID='VAT']/cbc:CompanyID"));
        $this->assertSame('58', $this->value($xpath, '//cac:PaymentMeans/cbc:PaymentMeansCode'));
        $this->assertSame($data['payment']['reference'], $this->value($xpath, '//cac:PaymentMeans/cbc:PaymentID'));
        $this->assertSame(SettingsRules::compact((string) setting('Seller.iban')), $this->value($xpath, '//cac:PayeeFinancialAccount/cbc:ID'));
        $this->assertSame('DEMODEFF', $this->value($xpath, '//cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID'));

        $this->assertSame(self::amount($data['totals']['vat']), $this->value($xpath, '/inv:Invoice/cac:TaxTotal/cbc:TaxAmount'));
        $this->assertSame(self::amount($data['vat_breakdown'][0]['taxable']), $this->value($xpath, '//cac:TaxSubtotal/cbc:TaxableAmount'));
        $this->assertSame('S', $this->value($xpath, '//cac:TaxSubtotal/cac:TaxCategory/cbc:ID'));
        $this->assertSame('23.00', $this->value($xpath, '//cac:TaxSubtotal/cac:TaxCategory/cbc:Percent'));
        $this->assertSame(self::amount($data['totals']['net']), $this->value($xpath, '//cac:LegalMonetaryTotal/cbc:LineExtensionAmount'));
        $this->assertSame(self::amount($data['totals']['gross']), $this->value($xpath, '//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount'));
        $this->assertSame(self::amount($data['totals']['payable']), $this->value($xpath, '//cac:LegalMonetaryTotal/cbc:PayableAmount'));

        $this->assertSame(count($data['lines']), $xpath->query('//cac:InvoiceLine')?->length);
        $this->assertSame('3', $this->value($xpath, '//cac:InvoiceLine[1]/cbc:InvoicedQuantity'));
        $this->assertSame('C62', $this->value($xpath, '//cac:InvoiceLine[1]/cbc:InvoicedQuantity/@unitCode'));
        $this->assertSame('Produkt A-1', $this->value($xpath, '//cac:InvoiceLine[1]/cac:Item/cbc:Name'));

        // quantity × price / base quantity is the line net amount
        foreach ($xpath->query('//cac:InvoiceLine') as $line) {
            $quantity = (int) $this->value($xpath, 'cbc:InvoicedQuantity', $line);
            $price    = (int) round((float) $this->value($xpath, 'cac:Price/cbc:PriceAmount', $line) * 100);
            $base     = (int) ($this->value($xpath, 'cac:Price/cbc:BaseQuantity', $line) ?: '1');
            $net      = (int) round((float) $this->value($xpath, 'cbc:LineExtensionAmount', $line) * 100);
            $this->assertSame($net, intdiv($quantity * $price, $base));
            $this->assertGreaterThanOrEqual(0, $price);
        }
    }

    public function testUblCreditNoteHasPositiveAmountsAndTheInvoiceReference(): void
    {
        $this->vatPayerSeller();
        $invoice    = $this->invoice(['taxId' => '2021111111'], '2027-02-01');
        $creditNote = (new InvoiceService())->creditNote($invoice, 'Returned', Time::parse('2027-02-05 09:00:00'));
        $xpath      = $this->xpath((new UblInvoiceExporter())->export($creditNote));

        $this->assertSame('CreditNote', $xpath->document->documentElement?->localName);
        $this->assertSame('381', $this->value($xpath, '/cn:CreditNote/cbc:CreditNoteTypeCode'));
        $this->assertSame('Returned', $this->value($xpath, '/cn:CreditNote/cbc:Note'));
        $this->assertSame($invoice->number, $this->value($xpath, '//cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID'));
        $this->assertSame('2027-02-01', $this->value($xpath, '//cac:BillingReference/cac:InvoiceDocumentReference/cbc:IssueDate'));
        $this->assertSame('2027-02-05', $this->value($xpath, '//cac:PaymentMeans/cbc:PaymentDueDate'));
        $this->assertSame(self::amount($invoice->total_gross), $this->value($xpath, '//cac:LegalMonetaryTotal/cbc:PayableAmount'));
        $this->assertSame(self::amount($invoice->data['totals']['vat']), $this->value($xpath, '/cn:CreditNote/cac:TaxTotal/cbc:TaxAmount'));
        $this->assertSame('3', $this->value($xpath, '//cac:CreditNoteLine[1]/cbc:CreditedQuantity'));
        $this->assertSame(0, $xpath->query('//cbc:DueDate')?->length);
    }

    public function testTheExporterIsSwappedThroughConfig(): void
    {
        $this->assertSame(UblInvoiceExporter::class, get_class_vars(InvoicesConfig::class)['einvoiceExporter']);

        $config                   = config(InvoicesConfig::class);
        $previous                 = $config->einvoiceExporter;
        $config->einvoiceExporter = MinimalXmlExporter::class;

        try {
            $invoice                    = $this->invoice();
            $invoice->einvoice_required = true;
            $invoice->xml_path          = null;

            $path = (new InvoiceDocuments())->xml($invoice);
        } finally {
            $config->einvoiceExporter = $previous;
        }

        $this->assertIsString($path);
        $this->assertStringEndsWith($invoice->number . '.xml', $path);
        $this->assertSame('<Invoice>' . $invoice->number . '</Invoice>', file_get_contents($path));
    }

    public function testANonVatPayerHasNoEInvoice(): void
    {
        $this->expectException(InvoiceException::class);

        (new UblInvoiceExporter())->export($this->invoice());
    }

    /**
     * Three pieces of A-1 (so the unit net price is not whole cents) and
     * a reduced-rate line, courier, bank transfer.
     *
     * @param array<string, mixed> $checkout
     */
    private function invoice(array $checkout = [], ?string $date = null): Invoice
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 3, $this->makeVariant('B-1', 450, [], 'reduced') => 1], $checkout);

        return (new InvoiceService())->issueForOrder($order, $date === null ? null : Time::parse($date . ' 10:00:00'));
    }

    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($xml), 'The XML is not well-formed.');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('inv', UblInvoiceExporter::NS_INVOICE);
        $xpath->registerNamespace('cn', UblInvoiceExporter::NS_CREDIT_NOTE);
        $xpath->registerNamespace('cac', UblInvoiceExporter::NS_CAC);
        $xpath->registerNamespace('cbc', UblInvoiceExporter::NS_CBC);

        return $xpath;
    }

    private function value(DOMXPath $xpath, string $query, ?DOMNode $context = null): string
    {
        $nodes = $xpath->query($query, $context);

        return $nodes !== false && $nodes->length > 0 ? trim((string) $nodes->item(0)?->textContent) : '';
    }

    private static function amount(int $cents): string
    {
        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv(abs($cents), 100), abs($cents) % 100);
    }
}
