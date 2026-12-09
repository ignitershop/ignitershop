<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Email as EmailConfig;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Mail\Libraries\SecretCipher;
use IgniterShop\Mail\Services\MailSettings;

/**
 * Settings › E-mail: the provider, its connection, the sender, and a test
 * e-mail. Changing the provider over htmx swaps in its connection fields.
 */
class MailController extends BaseController
{
    public function edit(): string
    {
        $settings = new MailSettings();
        $values   = $settings->formValues();
        $chosen   = $this->request->getGet('provider');

        if (is_string($chosen) && array_key_exists($chosen, $settings->providers())) {
            $values['provider'] = $chosen;

            if ($this->wantsFragment()) {
                return view('IgniterShop\Mail\Views\Admin\_connection', $this->connectionData($settings, $values, []));
            }
        }

        return $this->form($settings, $values);
    }

    public function update(): RedirectResponse|string
    {
        $settings = new MailSettings();
        $values   = $settings->normalize((array) $this->request->getPost());
        $valid    = $this->validateData($values, $settings->rules($values['provider']));
        $errors   = $valid ? [] : $this->validator->getErrors();

        if ($values['password'] !== '' && ! SecretCipher::available()) {
            $errors['password'] = lang('Mail.validation.noKey');
        }

        if ($errors !== []) {
            return $this->form($settings, [...$settings->formValues(), ...$values, 'password' => ''], $errors);
        }

        $settings->save($values, $this->request->getPost('forgetPassword') === '1');

        return redirect()->to(url_to('admin-mail'))->with('message', lang('Mail.saved'));
    }

    /**
     * Sends a test e-mail with the saved settings and says what the server
     * answered.
     */
    public function test(): RedirectResponse|ResponseInterface
    {
        $to = trim((string) $this->request->getPost('to'));

        if (! $this->validateData(['to' => $to], ['to' => ['label' => lang('Mail.test.to'), 'rules' => 'required|valid_email|max_length[191]']])) {
            return $this->answer(false, implode(' ', $this->validator->getErrors()));
        }

        $email = service('email');
        $email->initialize([...get_object_vars(config(EmailConfig::class)), ...(new MailSettings())->emailConfig()]);
        $email->setTo($to)
            ->setSubject(lang('Mail.test.subject'))
            ->setMessage(view('IgniterShop\Mail\Views\Email\test', ['provider' => (new MailSettings())->provider()->label()]));

        if ($email->send(false)) {
            return $this->answer(true, lang('Mail.test.sent', [$to]));
        }

        // The SMTP dialogue without headers and body: what the server refused
        $debug = trim(preg_replace('/\s+/', ' ', strip_tags($email->printDebugger([]))) ?? '');
        log_message('error', 'Test e-mail failed: {debug}', ['debug' => $debug]);

        return $this->answer(false, lang('Mail.test.failed') . ' ' . mb_substr($debug, 0, 500));
    }

    private function answer(bool $ok, string $message): RedirectResponse|ResponseInterface
    {
        if ($this->wantsFragment()) {
            return $this->response->setBody(view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $ok ? 'success' : 'danger', 'message' => $message]));
        }

        return redirect()->to(url_to('admin-mail'))->with($ok ? 'message' : 'error', $message);
    }

    /**
     * @param array<string, bool|int|string> $values
     * @param array<string, string>          $errors
     */
    private function form(MailSettings $settings, array $values, array $errors = []): string
    {
        $user = auth()->user();

        return view('IgniterShop\Mail\Views\Admin\index', [
            ...$this->connectionData($settings, $values, $errors),
            'senderFields'  => MailSettings::SENDER_FIELDS,
            'keyAvailable'  => SecretCipher::available(),
            'testRecipient' => $user === null ? '' : (string) $user->email,
            'defaultSender' => $this->defaultSender(),
        ]);
    }

    /**
     * @param array<string, bool|int|string> $values
     * @param array<string, string>          $errors
     *
     * @return array<string, mixed>
     */
    private function connectionData(MailSettings $settings, array $values, array $errors): array
    {
        $provider = $settings->provider((string) $values['provider']);
        $rules    = $settings->rules((string) $values['provider']);

        return [
            'values'    => $values,
            'errors'    => $errors,
            'providers' => $settings->providers(),
            'provider'  => $provider,
            'fields'    => $provider->fields(),
            'required'  => array_keys(array_filter($rules, static fn (array $rule): bool => str_starts_with($rule['rules'], 'required'))),
        ];
    }

    /**
     * What the sender is when its fields stay empty, for the hints.
     *
     * @return array{email: string, name: string}
     */
    private function defaultSender(): array
    {
        $email = config(EmailConfig::class);

        return [
            'email' => $email->fromEmail,
            'name'  => $email->fromName !== '' ? $email->fromName : (string) setting('Shop.name'),
        ];
    }
}
