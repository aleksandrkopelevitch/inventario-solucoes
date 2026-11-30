---
paths:
  - "app/Http/Controllers/MediaController.php"
  - "app/Http/Controllers/NotebookContextDocumentController.php"
  - "app/Http/Controllers/SubmissionSourceController.php"
  - "app/Rules/PublicUrl.php"
  - "app/Actions/Documentation/StoreDocumentationMedia.php"
  - "app/Http/Controllers/Concerns/EditsDocumentation.php"
  - "app/Support/Media/**"
  - "app/Support/Http/GuardedDownload.php"
  - "config/media-library.php"
  - "app/Support/Context/**"
  - "app/Contracts/Documentable.php"
  - "app/Models/DocumentationPage.php"
  - "app/Support/Documentation/DocumentationMediaResponse.php"
  - "app/Console/Commands/QueueDocumentationWebImagesCommand.php"
  - "resources/js/modules/docs-lightbox.js"
  - "resources/js/modules/avatar-upload.js"
---

## Media (Spatie MediaLibrary)

Only 6 models use `HasMedia`/`InteractsWithMedia`, each collection with its own purpose — there is no generic shared collection/conversion pair to reuse:

- `User` — `avatar` (single-file), with one registered conversion, `thumb` (120×120, `nonQueued()` since the source is tiny). `User::avatarUrl()` is null when no avatar was uploaded, and `x-ui.avatar` draws the person's initials. It fell back to `ui-avatars.com` until 2026-11-12 — a third-party DNS + TLS + image request on every page view for everybody without a photo (sidebar, user menu, `/docs` top bar), carrying the person's name — and the initials branch was never reached because the URL was never empty. The image-upload placeholder is an inline SVG for the same reason (it was `placehold.co`).
- `Notebook` — `context_documents` (`Notebook::CONTEXT_COLLECTION`), the "Assiste IA" context documents (PDF/image/text), served by `NotebookContextDocumentController` — never through `MediaController`/`files.show`. It lived on `Solution` until cadernos became the container: the chat is about a page, a page always has a notebook, and may have no solution at all.
- `DocumentationPage` — the `docs` collection (`Documentable::DOCS_COLLECTION = 'docs'`): images/files embedded in Markdown documentation, referenced as `/files/{id}` and served by `MediaController`/`files.show` (authenticated), `KnowledgeBaseController::file()` (`/docs`) or `PublicDocumentationController::file()` (magic-link, token-scoped, checked against the notebook's own pages). One queued conversion, `web` (`Documentable::WEB_CONVERSION`) — see "Documentation images have a lighter rendition" below. It is the only `Documentable`, but for a different reason — an image PASTED onto the canvas has to be servable at `/files/{id}`, and `MediaController::show()` authorizes by collection name alone, so nothing outside that name can be served at all.
- `SubmissionDiagram` — `submission_diagram` (`UPLOAD_COLLECTION`, `singleFile()`): the picture of one of a submission's four slots (AS IS, TO BE, C4 C1/C2), served by `submissions.diagrams.picture.show` through `PictureResponse`. Until 2026-11-27 AS IS / TO BE were drawn on a canvas, which also kept a `docs` collection (pasted pictures) and a `diagram` one (its PNG); a migration moved each PNG into the upload collection.
- `Submission` — `submission_sources` (`Submission::SOURCES_COLLECTION`), the gathered material behind a CATI submission, served by `SubmissionSourceController::show()`.
- `FlowspecChat` — `flowspec_attachments` (`FlowspecChat::ATTACHMENTS_COLLECTION`), files a person attached as context to an Especialista em Integrações conversation. Never served back to a browser at all: these are read for text or handed to the model as native attachments, and are deleted with the attachment row.

No model has more than one conversion, and nothing uses a `->image()` accessor. The `web` rendition lives in `App\Models\Concerns\HasWebImageRendition` and is used by `DocumentationPage` alone (the committee canvas's pasted pictures had it too, until the canvas was removed). The model resolves the trait's `registerMediaConversions` against `InteractsWithMedia`'s with `insteadof`.

**Logos, photos and hosting pictures get a THUMBNAIL** (`App\Support\Images\PublicImage`, since 2026-11-12): every upload goes through `PublicImage::store()`, which writes a 256 px WebP q85 beside the original in a `thumbs/` directory, and everything drawing them small — `x-ui.logo`, `x-ui.avatar`, the map, the hosting list — asks `PublicImage::url()`, which falls back to the original while no thumbnail exists. `images:thumbnails` fills the backlog on every deploy (as www-data). Dev measured 376 KB of originals → 20 KB of thumbnails. **`Solution` holds no media at all any more, and `Solution`/`Company` logos are NOT MediaLibrary** — `logo_path` is a plain string column, uploaded via `$request->file('logo')->store('{solution,company}-logos', 'public')` directly in `SolutionController`/`CompanyController`, a deliberately simpler mechanism since a logo needs no conversions/metadata.

Avatar/logo uploads (the six Person/Solution/Company Store+Update requests) all share `['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']`, and `avatar-upload.js` mirrors that list client-side so a doomed file never gets an encouraging preview — **keep the two in step**. `accept="image/*"` on the input is only a picker hint and enforces nothing. SVG is intentionally absent: Laravel 13's bare `image` rule rejects it unless written `image:allow_svg` (so it never actually worked, even while `mimes:` still listed it), and an SVG served from the public disk executes its own scripts when opened directly by URL. Documentation media is a different rule (`file`, not `image`) and **does** accept SVG. It is also the largest upload in the app — `max:102400` (100 MB) since 2026-10-15 — which makes three other limits load-bearing: `media-library.max_file_size` must stay at or above it (a test guards that, since a fake upload never trips Spatie's own check), and the droplet's PHP `upload_max_filesize`/`post_max_size` and nginx `client_max_body_size` must allow it too. Those last two live on the server, not in this repo; a request they cut off never reaches the FormRequest, so it fails as a 413 or an empty request instead of the PT-BR message.

The last two are read by the shared `App\Support\Context` extractors
(`SourceTextExtractor` + `SensitiveTextScanner`), which partition an upload into
text to inline vs. a PDF/image the model reads natively — the one piece of this
that two feature areas genuinely share. `App\Support\Context\NativeAttachmentType`
is the single place that decides which of the two a given file is.

Never register a new collection/conversion without checking the 7 above first. `MediaController::show()` authorizes by COLLECTION NAME alone, against `Documentable::DOCS_COLLECTION` — keep it comparing against the constant, never a `'docs'` literal.

### Documentation images have a lighter rendition (since 2026-10-15)

Every PNG/JPEG/WebP uploaded into a page (`DocumentationPage::WEB_IMAGE_TYPES`) gets a WebP copy at most 1600px wide — twice the 768px reading column — made on the queue. GIF is excluded (GD would flatten the animation) and so is SVG. Measured on the GitBook archives before shipping: the 40 heaviest images went from 57.9 MB to 3.4 MB.

Seven things about it that are easy to get wrong:

- **The URL never changes.** All three file routes go through `DocumentationMediaResponse`, which picks the file by `Sec-Fetch-Dest`: `image` (an `<img>`: the body, a card, the editor) gets the rendition, and anything else gets the upload. That covers a link to the file, a new tab, a download or a request with no header at all. So the Markdown still says `/files/{id}`, nothing was rewritten, and a PNG attached as a FILE is never handed over re-encoded. Responses carry `Vary: Sec-Fetch-Dest`.
- **`?original=1` forces the upload.** The lightbox (`docs-lightbox.js`) needs it, because its preload is an image request too. It opens on the light copy and swaps the original in when it arrives, showing "Carregando imagem completa…" meanwhile.
- **The rendition is served only once generated, and only while it is SMALLER than the upload.** A small palette PNG can grow in the WebP encoder. Until the queued job runs, the upload is what goes out.
- **`nonOptimized()` is deliberate.** Otherwise the package hands the WebP to `cwebp` whenever that binary is installed, so the server's toolbox would decide the output. Height is capped at 16000 because GD cannot write a WebP past 16383px.
- **The backlog is filled by `documentation:web-images`, on every deploy.** It is not `media-library:regenerate --only-missing`: that dispatches a job for every convertible media and lets each discover there is nothing to do. This command asks the database first, so it queues nothing once everything has a rendition. It also counts, rather than queues, rows whose file is missing on disk. It only DISPATCHES: the workers write the files as www-data. Envoy runs it with `sudo -u www-data` anyway, so a root run can't create the day's log file as root.
- **Only raster images, PDF and plain text open in place** (`DocumentationMediaResponse::INLINE_TYPES`, by the DETECTED type). Everything else, SVG first, is `Content-Disposition: attachment` with a `sandbox` CSP, and every file carries `nosniff`. Documentation accepts SVG uploads from editors, and an SVG opened as a document runs its own `<script>` on this origin with the viewer's session (found 2026-11-02). An `<img>` ignores the disposition, so SVGs in a page still draw.
- **These routes now answer `If-Modified-Since` with a 304 — and, since 2026-11-12, tell the browser not to ask at all.** A final answer (the rendition; a type that never gets one; a rendition the encoder made bigger; anything asked for as a document or with `?original=1`) is `Cache-Control: private, max-age=2592000, immutable`, because the file behind a media id never changes. The one answer that is NOT final — an `<img>` served the upload while the conversion is still on the queue — is `no-cache`, so it comes back for the lighter file. Before this there was no `Cache-Control` at all, which Symfony fills as `must-revalidate`: every image on every page view went through the whole Laravel stack to answer 304.
- **A committee drawing's PICTURE is served by `App\Support\Documentation\PictureResponse`** (`submissions.diagrams.picture.show`, its only route since the catalog's diagrams were removed on 2026-11-27) with `Last-Modified`, an `ETag` and the same split: `?v={media id}` (which every `<img>` the app emits carries — `PictureResponse::versionedUrl()`) is `private, immutable` for a year, since a save makes a new row with a new id; the bare URL is `no-cache`. It used to be Spatie's `toResponse()` (`must-revalidate`, no validator) and a bare `readfile()` stream, so every view re-downloaded the whole PNG.

Body images also carry `loading="lazy"` now (`GitbookRenderer::deferImages()`, appended after the parse because a body image is raw `<figure><img>` HTML with no node to decorate).

QA trap: the dev queue is `database`. A page seeded through tinker gets its renditions inline only with `config(['media-library.queue_connection_name' => 'sync'])`. Running a worker to drain one conversion would also run whatever else is waiting in the dev `jobs` table.

### SSRF surface — documentation editor's "paste image URL"
`EditsDocumentation::storeDocumentationMedia()` (used by `NotebookPageController`) has two upload paths: a multipart `file`, or a `url` the SERVER downloads via Spatie's `addMediaFromUrl()` (Editor.js's Image plugin "paste a URL" flow), both through `App\Actions\Documentation\StoreDocumentationMedia`. The gate reaching this is `update` on a page's caderno, which since the Writer role landed means an **editor**, not only an admin. Two guards, and each one alone is not enough:

- **`App\Rules\PublicUrl` on the request** validates the RESOLVED IP of the pasted address (`FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE`). `starts_with:http://,https://` — Spatie's own internal check — is no guard at all. A resolver error fails closed (no addresses → refused), never as an exception.
- **`App\Support\Media\GuardedMediaDownloader`** (`media-library.media_downloader`) is what the download goes through, and it re-checks EVERY redirect hop (`App\Support\Http\GuardedDownload`, shared with the MCP's picture arguments). Until 2026-11-30 the download was Spatie's default, a bare `fopen()` that follows redirects on its own, so the request's check judged only the first address: a public redirector answering 302 to `127.0.0.1` passed it. Production was probed exactly that way on 2026-11-29. Keep the downloader configured; a request-side check cannot see a redirect.

What only the download reveals — a 404, a body that is not an image, a refused hop, a name ending in `.php` — is the person's input being refused, so `StoreDocumentationMedia` turns those Spatie exceptions into a 422 with a PT-BR message (they were 500s and ERROR log lines). A missing disk stays a 500.

DNS is resolved at validation time and again by the client, so a DNS-rebinding race stays open — an accepted, documented residual, not something either guard claims to solve.
