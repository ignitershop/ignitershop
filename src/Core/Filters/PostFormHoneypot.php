<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\Honeypot;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

/**
 * The framework's honeypot, but only in forms that POST, and without
 * inline CSS.
 *
 * The stock filter appends the hidden field to every form, so GET forms
 * (catalog search, filters) carried an empty `honeypot=` in their URLs.
 * The check on the way in only reads POST data anyway.
 *
 * With CSP enabled the stock library also adds a nonced <style> block to
 * hide its container. The container here uses the `hidden` attribute
 * instead (Registrar), so the field is attached directly and the policy
 * needs no style nonce.
 *
 * @internal
 */
final class PostFormHoneypot extends Honeypot
{
    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $body = $response->getBody();

        if (! is_string($body) || ! str_contains(strtolower($body), '</form>')) {
            return null;
        }

        $field = $this->field();

        // Only the end tag of a form that POSTs gets the field
        $withField = preg_replace_callback(
            '#<form\b([^>]*)>(.*?)</form>#is',
            static fn (array $form): string => preg_match('#\bmethod\s*=\s*["\']?post\b#i', $form[1]) === 1
                ? '<form' . $form[1] . '>' . $form[2] . $field . '</form>'
                : $form[0],
            $body,
        );

        if ($withField !== null) {
            $response->setBody($withField);
        }

        return null;
    }

    private function field(): string
    {
        $config = config('Honeypot');
        $field  = str_ireplace(['{label}', '{name}'], [$config->label, $config->name], $config->template);

        return $config->hidden ? str_ireplace('{template}', $field, $config->container) : $field;
    }
}
