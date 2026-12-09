<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Entities\ReviewPhoto;
use IgniterShop\Reviews\Enums\ReviewStatus;
use IgniterShop\Reviews\Exceptions\ReviewException;
use IgniterShop\Reviews\Libraries\ReviewPhotoFiles;
use IgniterShop\Reviews\Libraries\ReviewPhotoViews;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Models\ReviewPhotoModel;
use IgniterShop\Reviews\Services\ReviewService;

/**
 * Marketing › Reviews: moderation. Pending reviews first; each row
 * approves, rejects, deletes or answers in place over htmx.
 */
class ReviewController extends BaseController
{
    public function index(): string
    {
        $status = (string) $this->request->getGet('status');
        $status = $status === 'all' ? '' : (ReviewStatus::tryFrom($status) ?? ReviewStatus::Pending)->value;
        $page   = max(1, (int) $this->request->getGet('page'));
        $config = config(ReviewsConfig::class);
        $model  = model(ReviewModel::class, false);
        $result = $model->search($status, $page, $config->adminPerPage, $this->defaultLocale());

        return view('IgniterShop\Reviews\Views\Admin\index', [
            'reviews'   => $result['reviews'],
            'photos'    => ReviewPhotoViews::of($result['reviews'], true),
            'total'     => $result['total'],
            'status'    => $status === '' ? 'all' : $status,
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $config->adminPerPage)),
            'pending'   => $model->countPending(),
        ]);
    }

    public function approve(int $id): RedirectResponse|ResponseInterface|string
    {
        $review = (new ReviewService())->approve($this->review($id));

        return $this->answer($review, lang('Reviews.admin.approved'));
    }

    public function reject(int $id): RedirectResponse|ResponseInterface|string
    {
        $review = (new ReviewService())->reject($this->review($id));

        return $this->answer($review, lang('Reviews.admin.rejected'));
    }

    public function reply(int $id): RedirectResponse|ResponseInterface|string
    {
        try {
            $review = (new ReviewService())->reply($this->review($id), (string) $this->request->getPost('reply'));
        } catch (ReviewException $e) {
            return $this->failure(implode(' ', $e->getErrors()));
        }

        return $this->answer($review, lang('Reviews.admin.replied'));
    }

    public function delete(int $id): RedirectResponse|ResponseInterface|string
    {
        (new ReviewService())->delete($this->review($id));
        $feedback = view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => lang('Reviews.admin.deleted')]);

        if ($this->wantsFragment()) {
            return $feedback;
        }

        return redirect()->back()->with('message', lang('Reviews.admin.deleted'));
    }

    /**
     * A JPEG rendition of a review photo, wherever it is kept: those of
     * pending and rejected reviews are not in the public folder.
     */
    public function photo(int $id, int $width): ResponseInterface
    {
        $photo = model(ReviewPhotoModel::class, false)->find($id);
        $file  = $photo instanceof ReviewPhoto ? (new ReviewPhotoFiles())->rendition($photo, $width) : null;

        if ($file === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody((string) file_get_contents($file));
    }

    private function review(int $id): Review
    {
        $review = model(ReviewModel::class, false)->find($id);

        if (! $review instanceof Review) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $review;
    }

    private function answer(Review $review, string $message): RedirectResponse|string
    {
        if ($this->wantsFragment()) {
            $row = model(ReviewModel::class, false)->search('', 1, 1, $this->defaultLocale(), $review->id)['reviews'][0] ?? $review;

            return view('IgniterShop\Reviews\Views\Admin\_row', ['review' => $row, 'photos' => ReviewPhotoViews::of([$row], true)[(int) $row->id] ?? []])
                . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => $message]);
        }

        return redirect()->back()->with('message', $message);
    }

    private function failure(string $message): RedirectResponse|ResponseInterface
    {
        if ($this->wantsFragment()) {
            return $this->response->setHeader('HX-Reswap', 'none')
                ->setBody(view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'danger', 'message' => $message]));
        }

        return redirect()->back()->with('error', $message);
    }

    private function defaultLocale(): string
    {
        return config('App')->defaultLocale;
    }
}
