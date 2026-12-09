# Media

`IgniterShop\Media` stores files that belong to something else (a product's manual, a data sheet, a video) and serves them with safe headers. It does not decide who may see a file: the domain that owns the file does. Product photos are not media files; they are re-encoded images with renditions (`IgniterShop\Catalog\Libraries\ImageProcessor`).

## What is stored

One table, `media`, for every kind of owner:

| Column | Meaning |
|---|---|
| `public_id` | ULID, the only id in URLs |
| `source`, `source_id` | the owner's kind (e.g. `product`) and its id; no foreign key, so any domain can own files |
| `title` | optional; without it the file name is shown |
| `original_name` | the uploaded name, cleaned (no path, no control or text-reversing characters, at most 255 bytes); only shown and used for downloads |
| `file_key` | where the file is in the store, e.g. `3f/a9/3fa9…c2.pdf`; chosen by the store, never by a user |
| `mime`, `size` | the type read from the content at upload, and the size in bytes |
| `is_public` | whether anyone may download it (while the owner is published) |
| `position` | order among the owner's files |
| `uploaded_by` | the staff member, kept as `null` when the user is deleted |

A file is deleted together with its row, so there is no soft delete.

## Uploads

`MediaService::upload($source, $sourceId, $file, ['title' => …, 'public' => …])` takes an `UploadedFile` or a local path (imports):

1. The size must be above zero and at most `maxBytes`.
2. The type is read from the content with finfo. The client's name never decides it. It only tells apart formats that share a container:
   - a ZIP is a `.docx`, `.xlsx`, `.pptx`, `.odt` or `.ods` only when it holds that format's parts;
   - an OLE file is a `.doc`, `.xls` or `.ppt`;
   - plain text named `.csv` is a CSV.
3. The type must be in `types` and its extension in `allowed`. HTML, SVG, XML and scripts are never accepted.
4. The file is copied into the store under a random name with the extension of the detected type. The uploaded file is left alone.

The service also renames (`update()`), publishes or hides, reorders (`reorder()`), deletes a file with its stored copy (`delete()`), and deletes all files of an owner (`deleteAllOf()`). Staff changes go to the audit log against the owner, e.g. `product.updated` with `file`, `file title (…)` or `file public (…)`.

## Serving

| Address | Who | Cache |
|---|---|---|
| `files/{ulid}/{name}` | anyone, when the file is public and `MediaSourceInterface::isPublished()` says the owner is shown (a product is active) | `public, max-age=publicMaxAge` |
| `admin/media/{ulid}` | staff with `admin.access` (app Registrar) whom `MediaSourceInterface::canManage()` lets in | `private, no-cache` |

The public address is `files/…`, not `media/…`, because the web server serves `/media/*` as static image renditions and never passes it to PHP. The name segment is only for people and saved files. Anything not served is a plain 404, so an address never shows that a file exists.

Headers (`IgniterShop\Media\Libraries\FileServer`):

- `Content-Type` is the stored type, with `X-Content-Type-Options: nosniff`.
- `Content-Disposition` is `inline` only for PDF, JPEG, PNG, WebP, GIF, plain text, MP4, WebM and MP3 (`MediaTypes::INLINE`). Everything else, and any file with `?download=1`, is an `attachment`. The original name goes in `filename*` (RFC 5987, UTF-8) with an ASCII fallback in `filename`.
- `Content-Security-Policy` is the file's own policy, not the page policy:
  - PDF: no script, `object-src 'self'`, `frame-ancestors 'self'`. The shop may frame it for the preview, nobody else may. A sandbox would stop the browser's PDF viewer, so there is none.
  - Anything else: `sandbox; default-src 'none'; frame-ancestors 'none'`.
- `Cross-Origin-Resource-Policy: same-origin`.
- `ETag` and `Last-Modified`: a repeated request gets 304.
- `Accept-Ranges: bytes`: one `Range` gets 206, which video and audio players use to seek. A range past the end gets 416, and several ranges get the whole file.

The app CSP allows `frame-src 'self'` for the PDF preview. Public downloads are left out of CSRF, so they start no session.

## Previews

The shared viewer (`public/assets/js/lightbox.js`, template `app/Views/Layouts/_lightbox.php`) opens any `a[data-lightbox]`. `data-lightbox-type` says how:

| Type | Shown as |
|---|---|
| `image` (default) | the picture, zoom on click |
| `pdf` | the browser's PDF viewer in a frame |
| `video`, `audio` | the native player |
| `file` | icon, name (`data-name`), size (`data-size`) and a download button |

`data-download` adds a download button to the bar. An element marked `data-lightbox-icon` inside the link gives the icon of the file card. `MediaTypes::kind($mime)` gives the type and `Media::kind()` does the same on an entity.

`helper('media')` gives `media_icon($mime)`, the Tabler `file-type-*` icon of a type (a family icon for other images, video, audio and text, else `file`), and `media_size($bytes)` ("1,2 MB" in the current locale).

## Config

`IgniterShop\Media\Config\Media`, `.env` prefix `media.`:

| Setting | Meaning | Default |
|---|---|---|
| `store` | the `FileStoreInterface` class | `LocalFileStore` |
| `path` | root of the local store, outside the web root | `writable/media-files/` |
| `maxBytes` | largest file | 25 MB |
| `allowed` | accepted extensions, comma-separated | `pdf,jpg,png,webp,gif,txt,csv,doc,docx,xls,xlsx,ppt,pptx,odt,ods,mp4,webm,mp3` |
| `types` | known MIME type => stored extension; a type missing here is never accepted | see the class |
| `sources` | `source` => `MediaSourceInterface` class, added by owning domains | `product` (Catalog) |
| `publicMaxAge` | cache lifetime of a public file, seconds | 3600 |

Back up `writable/media-files` with the rest of `writable`.

## Extension points

- **Storage:** implement `IgniterShop\Media\Contracts\FileStoreInterface` (`put`, `exists`, `size`, `lastModified`, `readStream`, `delete`) and set `media.store`. The class is built with the Media config. A store chooses its own keys, and must refuse keys it did not make. `LocalFileStore` accepts only `xx/yy/<32 hex>.<ext>`.
- **Owners:** a domain that attaches files implements `IgniterShop\Media\Contracts\MediaSourceInterface` and registers it from its Registrar:

  ```php
  public static function Media(): array
  {
      return ['sources' => [ProductDocuments::SOURCE => ProductDocuments::class]];
  }
  ```

  `canManage($user, $media)` decides staff access, and `isPublished($media)` whether a public file may be served now. A file whose source is not registered is served to nobody.

## Product documents

`IgniterShop\Catalog\Libraries\ProductDocuments` (`source` = `product`, managed with `catalog.manage`, public while the product is active):

- **Admin:** the "Dokumenty" tab of the product edit page (`ProductDocumentController`, `public/assets/js/product-documents.js`).
  - Files are dropped or picked and sent one by one with progress. Each one is public or internal, as set by the switch above the upload area.
  - The title and the public switch save themselves (htmx).
  - Drag to reorder (Alpine sort). Delete asks for a confirmation.
  - The preview opens in the viewer through the staff address. Without JavaScript, a plain multi-file form does the upload.
- **Storefront:** the product page lists the public documents as "Dokumenty na stiahnutie", each with its type icon, extension and size. A click opens the preview in the viewer, and a separate button downloads the file.
- **Import:** `catalog:import` takes `"documents"` per product, see [catalog-import.md](catalog-import.md).
