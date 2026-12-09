<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Inquiries\Services\InquiryRequests;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageView;

/**
 * The base of a request type's form controller: the package that registers
 * a type extends it with its form and submit actions, sends the posted form
 * with submitRequest() and points its confirmation route at sent(). The
 * platform itself has no request form.
 */
abstract class InquiryController extends BaseController
{
    /**
     * Session key with the public ids of the requests this visitor sent;
     * only those confirmation pages open.
     */
    public const string SESSION_KEY = 'inquiries_sent';

    /**
     * @var list<string>
     */
    protected $helpers = ['form'];

    /**
     * The confirmation page of a sent request (the type's route taking the
     * public id): only for the visitor who sent it.
     */
    public function sent(string $publicId): string
    {
        $sent    = session(self::SESSION_KEY);
        $inquiry = is_array($sent) && in_array($publicId, $sent, true)
            ? model(InquiryModel::class, false)->findByPublicId($publicId)
            : null;

        if (! $inquiry instanceof Inquiry) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');

        return view('IgniterShop\Inquiries\Views\Shop\sent', ['inquiry' => $inquiry]);
    }

    /**
     * Sends a request of the type from the posted form (its fields and
     * photos[]) and redirects to the confirmation page (a route taking the
     * public id), or back to the form with the errors.
     */
    protected function submitRequest(string $type, string $formUrl, string $sentRoute): RedirectResponse
    {
        $requests = new InquiryRequests();
        $post     = $this->request->getPost($requests->fields($type));
        $back     = redirect()->to($formUrl)->withInput();
        $files    = $this->photoFiles();

        if ($files === null) {
            return $back->with('errors', ['photos' => lang('Inquiries.errors.photoUpload')]);
        }

        $userId = auth()->id();

        try {
            $inquiry = $requests->submit(
                $type,
                is_array($post) ? $post : [],
                $files,
                $userId === null ? null : (int) $userId,
                $this->request->getIPAddress(),
                $this->locale(),
            );
        } catch (InquiryException $e) {
            return $back->with('errors', $e->getErrors());
        }

        return $this->sentRedirect($inquiry, $sentRoute);
    }

    /**
     * The temporary files of the uploaded photos (none chosen: an empty
     * list), or null when an upload failed.
     *
     * @return list<string>|null
     */
    protected function photoFiles(): ?array
    {
        $files = [];

        foreach ($this->uploads() as $upload) {
            if ($upload->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if (! $upload->isValid()) {
                return null;
            }

            $files[] = $upload->getTempName();
        }

        return $files;
    }

    /**
     * Remembers the sent request in the session (only those confirmation
     * pages open) and redirects to its confirmation page.
     */
    protected function sentRedirect(Inquiry $inquiry, string $route): RedirectResponse
    {
        $sent   = session(self::SESSION_KEY);
        $sent   = is_array($sent) ? array_slice($sent, -9) : [];
        $sent[] = $inquiry->public_id;
        session()->set(self::SESSION_KEY, $sent);

        return redirect()->route($route, [$inquiry->public_id]);
    }

    /**
     * The uploaded photos, whether sent as photos[] or a single photos.
     *
     * @return list<UploadedFile>
     */
    protected function uploads(): array
    {
        if (! $this->request instanceof IncomingRequest) {
            return [];
        }

        $files = $this->request->getFileMultiple('photos');

        if ($files === null) {
            $file  = $this->request->getFile('photos');
            $files = $file instanceof UploadedFile ? [$file] : [];
        }

        return array_values(array_filter($files, static fn ($file): bool => $file instanceof UploadedFile));
    }

    /**
     * Name, e-mail and phone of the signed-in customer, to prefill the form.
     *
     * @return array{name: string, email: string, phone: string}
     */
    protected function contactDefaults(): array
    {
        $defaults = ['name' => '', 'email' => '', 'phone' => ''];
        $user     = auth()->user();

        if (! $user instanceof User) {
            return $defaults;
        }

        $defaults['email'] = (string) $user->email;
        $customer          = model(CustomerModel::class, false)->findByUserId((int) $user->id);

        if ($customer instanceof Customer) {
            $defaults['name']  = trim($customer->first_name . ' ' . $customer->last_name);
            $defaults['phone'] = (string) $customer->phone;
        }

        return $defaults;
    }

    protected function privacyUrl(): ?string
    {
        $page = (new PageService())->publishedByCode('privacy', $this->locale());

        if (! $page instanceof PageView) {
            return null;
        }

        $url = route_to('page', $page->slug);

        return is_string($url) ? $url : null;
    }

    protected function locale(): string
    {
        return $this->request instanceof IncomingRequest ? $this->request->getLocale() : config('App')->defaultLocale;
    }
}
