# Reviews

The `Reviews` domain lets customers review the products they bought. Every review comes from a line of a sent order, so each one is a verified purchase, and the storefront says how reviews are verified, as EU consumer law asks.

## How a review is written

- **The review page of an order**, `review/{order public id}`, has a card per product of the order (one per product, from lines whose variant still exists). It opens with a signed link (`Libraries\ReviewLinks`, valid for `linkLifetimeDays`) or, without a signature, for the signed-in owner of the order. Anyone else gets a 404, and an expired link a 410 page that explains it.
- Only sent orders (`shipped` or `completed`) can be reviewed, one review per product of the order.
- The form asks for 1 to 5 stars, an optional title, the text and the name shown with the review. The name is suggested from the billing name, shortened ("Jana N.", `Libraries\AuthorName`). Submits are rate limited per IP (`review-throttle`, `attemptsPerMinute`) and posted to the same signed URL; htmx swaps the card.
- Customers with an account get a "Review" link next to each sent order in their account (`Cells\OrderReviews`).

## Customer photos

A review can carry up to `maxPhotos` photos (default 3, 0 switches them off), chosen in the same form (multipart, also over htmx).

- Every upload goes through `IgniterShop\Catalog\Libraries\ImageProcessor` with `Config\ReviewPhotos`: the type is read from the content (JPEG, PNG or WebP only), size and dimensions are limited, and the image is re-encoded under a random name, which drops EXIF data such as GPS position and camera. The original goes to `writable/media/reviews/`, renditions (320 px thumbnail and up to 1280 px) to `public/media/reviews/`.
- Photos are processed before the review is stored; a refused photo stops the whole review and leaves no files behind. Rows live in `review_photos` (cascade with the review).
- They are shown only with an approved review: thumbnails under the text open the full-screen viewer.
- Only an approved review's renditions are in `public/media/reviews/`. Those of a pending or rejected review are kept next to the original in `writable/media/reviews/` (`Libraries\ReviewPhotoFiles`), so their URLs stop working the moment a review is rejected; approving it moves them back. The moderation list shows every photo through an admin-only route (`admin/reviews/photos/{id}/{width}`, permission `reviews.manage`), so staff see them before publishing.
- `reviews:prune-photos` (daily at 03:35, `app/Config/Tasks.php`) deletes the photos, files and rows, of reviews rejected more than `ReviewPhotos::$rejectedPhotoDays` ago (default 30, counted from the rejection; null or 0 keeps them). The review itself stays. The job also takes any photo of a review that is not approved out of the public folder, which covers photos stored before this rule.
- Deleting a review deletes its photo files (`ReviewService::delete()`).
- Erasing a customer (`CustomerService::anonymise()`, event `customer.erased`) keeps their reviews with the rating and text, but publishes them under a neutral author name (`Reviews.erasedAuthor` in the review's language), drops the IP address and deletes the photos with their files (`ReviewService::forgetCustomer()`). Delete a review in the moderation list if its text itself identifies the person.

## Moderation

Marketing › Reviews (`admin/reviews`, permission `reviews.manage`, granted to admins and superadmins) lists pending reviews first, with tabs for published, rejected and all. Each row publishes, rejects, deletes or answers publicly over htmx. With `autoApprove` a review is published at once.

`Services\ReviewService` does every change, recounts the product's stars in `product_review_stats` (`Services\ReviewStats`) and fires `review.changed` (Review, action: `submitted`, `approved`, `rejected`, `replied`, `deleted`).

## On the storefront

The Shop domain asks for ratings through `IgniterShop\Shop\Contracts\ProductRatingProviderInterface`; this domain registers `Libraries\RatingProvider` in `Shop::$ratingProviders`, so the Shop never depends on it.

- Product cards and the product page show the stars, the average and the count.
- The product page has a reviews section (`Cells\ProductReviews`): the average with the share of each star, published reviews with "Verified purchase", the variant and the seller's reply, a "show more" button (htmx, `reviews/product/{id}?page=`) and the sentence on how reviews are verified. The hint and that sentence mention an e-mail with a review link only when requests are on and need no marketing consent; otherwise they say that customers with an account can review from their list of orders.
- The product's JSON-LD gets `aggregateRating` and up to `Shop::$jsonLdReviews` reviews, only when there are published reviews.

## Review requests

Off by default. When turned on, `reviews:request` (hourly, `app/Config/Tasks.php`) queues one e-mail per sent order (`review-request` job on `mailQueue`):

- sent between `requestDelayDays` and `requestMaxAgeDays` ago (the first move to shipped or completed), never asked before (`review_requests`, claimed with an insert so overlapping runs never ask twice);
- with `requireMarketingConsent` (the default), only customers with marketing consent who were not erased;
- not when everything in the order is already reviewed.

The e-mail uses the shared frame (IgniterShop\Mail): a button to the signed review page, the seller in the footer, and a signed link that withdraws the customer's marketing consent (`reviews/unsubscribe/{customer id}`, also sent as `List-Unsubscribe`). `php spark reviews:request --dry-run` lists the orders that would be asked, even while requests are off.

Like cart reminders, a review request is an e-mail the customer did not ask for; asking only customers with consent is the conservative reading of the ePrivacy rules. Turn `requireMarketingConsent` off only after the privacy policy covers it and a lawyer has confirmed it.

## Settings and configuration

Marketing › Reviews › Settings (`admin/reviews/settings`, superadmins: `admin.settings`) stores `autoApprove`, `requestsEnabled`, `requireMarketingConsent`, `requestDelayDays` and `requestMaxAgeDays` with codeigniter4/settings; `Config\Reviews::current()` puts them over the defaults. Changes are recorded in the audit log.

`IgniterShop\Reviews\Config\Reviews`, overridable in `.env` with the prefix `reviews.`:

| Key | Default | Meaning |
|---|---|---|
| `requestsEnabled` | `false` | e-mail review requests |
| `requireMarketingConsent` | `true` | ask only customers with marketing consent |
| `requestDelayDays` | 7 | days after the order was sent |
| `requestMaxAgeDays` | 60 | older orders are never asked |
| `requestBatch` | 200 | requests queued per run |
| `linkLifetimeDays` | 60 | validity of the signed review link |
| `autoApprove` | `false` | publish without moderation |
| `attemptsPerMinute` | 10 | review submits per IP and minute |
| `nameMaxLength`, `titleMaxLength`, `bodyMinLength`, `bodyMaxLength`, `replyMaxLength` | 60, 120, 10, 5000, 5000 | form limits |
| `maxPhotos` | 3 | photos per review, 0 for none |
| `perPage`, `adminPerPage` | 5, 25 | reviews per page |
| `mailQueue` | `emails` | queue of the request e-mails |

`Config\ReviewPhotos` (prefix `reviewPhotos.`) extends the product image config: storage paths, `rejectedPhotoDays` (30), `maxBytes` (10 MB), `maxSide`, `maxPixels`, rendition `widths` (320, 1280) and qualities. Anyone with a review link can upload, so its limits are tighter than for product images: `maxPixels` is 24 MP (about 100-120 MB once GD decodes it), and `originalMaxSide` (2560) scales the photo down before it is turned upright, so GD never holds two full-size copies.
