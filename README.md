<!--
Copyright © Bruno Pelaquin. All rights reserved.
-->

# Magento 2 Gallery Image Optimizer

Asynchronous image optimization for Magento 2 Admin uploads and existing files in `pub/media`.

The module saves the original upload immediately, creates a persistent background job, and lets Magento cron optimize the image later. The built-in provider uses the [Tinify API](https://tinify.com/developers/reference/api), while provider contracts and the DI pool allow other services to be added without changing the queue.

## Features

- Does not block the Admin upload while an external API processes the image.
- Automatically schedules supported images uploaded through the Magento Admin uploader, including Page Builder, WYSIWYG and product media flows.
- Provides a resumable CLI scan for existing images in `pub/media`.
- Supports JPEG, PNG, WebP and AVIF through Tinify.
- Preserves the original format and dimensions.
- Verifies the original SHA-256 hash immediately before replacing the file.
- Writes the optimized image to a temporary file and replaces the original atomically.
- Resumes Media Gallery synchronization after an interrupted process without compressing the image again.
- Deduplicates active jobs and remembers the hash of completed optimizations.
- Limits input bytes, output bytes, pixels, queue size and provider timeout.
- Pauses Tinify jobs when the configured monthly limit or the API account limit is reached.
- Uses a global worker lock to prevent concurrent cron executions.
- Creates sanitized logs and never stores credentials or image binary data in the job table.
- Includes `pt_BR` translations.

## Requirements

- Magento Open Source or Adobe Commerce with the Magento `2.4.9` component series.
- PHP `8.3`, `8.4` or `8.5`.
- Local filesystem media storage (`remote_storage/driver = file`).
- A working Magento cron configuration.
- A [Tinify API key](https://tinify.com/developers).
- Outbound HTTPS access to `api.tinify.com`.
- Writable `pub/media` and Magento `var` directories.

The module is developed and tested on Magento Open Source 2.4.9 and PHP 8.5. Compatibility with older Magento component series is not declared by `composer.json`.

## Installation

### Composer

After the package is available through Packagist or another configured Composer repository:

```bash
composer require pelaquin/module-gallery-image-optimizer
bin/magento module:enable Pelaquin_GalleryImageOptimizer
bin/magento setup:upgrade
bin/magento cache:flush
```

### Manual installation from GitHub

From the Magento installation root:

```bash
mkdir -p app/code/Pelaquin
git clone https://github.com/https-pelaquin/magento2-gallery-image-optimizer.git \
    app/code/Pelaquin/GalleryImageOptimizer

bin/magento module:enable Pelaquin_GalleryImageOptimizer
bin/magento setup:upgrade
bin/magento cache:flush
```

Run Magento CLI commands as the filesystem owner. Back up the database before `setup:upgrade` in production.

Production deployments may also require the normal project build steps:

```bash
bin/magento setup:di:compile
bin/magento setup:static-content:deploy
```

Confirm the installation:

```bash
bin/magento module:status Pelaquin_GalleryImageOptimizer
bin/magento setup:db:status
bin/magento image-optimizer:media:enqueue --help
```

## Configuration

Open:

`Stores > Configuration > Pelaquin > Image Optimizer`

Configure the Tinify API key before enabling the module.

| Group | Field | Default | Description |
|---|---|---:|---|
| General Settings | Enabled | No | Enables new scheduling and background processing. |
| General Settings | Provider | Tinify | Provider used by newly scheduled jobs. |
| General Settings | Background Timeout | 120 seconds | Total provider timeout. Accepted range: 1 to 300 seconds. |
| Safety Limits | Maximum Input Size | 52,428,800 bytes | Files larger than 50 MiB are not scheduled. |
| Safety Limits | Maximum Optimized Size | 62,914,560 bytes | Provider responses larger than 60 MiB are rejected. |
| Safety Limits | Maximum Pixels | 100,000,000 | Maximum value of width multiplied by height. |
| Providers > Tinify | API Key | Empty | Stored encrypted by Magento. |
| Providers > Tinify | Monthly Compression Limit | 0 | `0` trusts the account limit returned by Tinify. Set a known plan limit to pause proactively. |
| Queue | Maximum Pending Jobs | 500 | Global maximum for active jobs. Accepted range: 1 to 5,000. |
| Queue | Job Retention Days | 30 | Retention for failed and discarded jobs. Completed jobs are kept for deduplication. |

The fields support Magento configuration scopes. The built-in generic Admin upload interceptor and the media scan command use the default store context because files in `pub/media` are physical, shared assets. Custom integrations may call `OptimizationSchedulerInterface::schedule()` with an explicit Store View ID when they own that scope.

## Magento cron

The module registers `bp_gallery_image_optimizer_process` in the `default` cron group and schedules it every minute. Each execution:

1. Acquires a global lock.
2. Recovers jobs interrupted for more than 10 minutes.
3. Removes up to 100 expired failed or discarded jobs.
4. Processes up to three eligible image jobs.
5. Releases the lock.

Ensure Magento cron is installed and running. Refer to Adobe's [Configure and run cron jobs](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs) documentation.

Common verification commands:

```bash
bin/magento cron:run --group=default
bin/magento image-optimizer:jobs:process
```

`image-optimizer:jobs:process` runs the same locked batch used by cron. It is useful for controlled tests and diagnostics, but it does not replace a permanent Magento cron configuration.

## Automatically optimized Admin uploads

When enabled, the module intercepts successful saves performed by `Magento\Framework\File\Uploader` in the Admin area.

The upload response is returned before Tinify is called. If scheduling fails, the image remains saved and Magento displays a warning instead of failing the original upload.

Only files that:

- are physically inside `pub/media`;
- are detected as an image;
- are supported by the selected provider; and
- satisfy the configured byte and pixel limits

are added to the queue.

Frontend uploads and imports are not automatically intercepted. Use the media scan command or the scheduler API when those files also need optimization.

## Schedule existing `pub/media` images

Schedule existing media without waiting for the optimization itself:

```bash
bin/magento image-optimizer:media:enqueue
```

The command scans incrementally and stops when the configured queue is full. Run it again after cron has completed some jobs. Active files and files whose current hash matches a completed optimization are skipped, so repeated scans are safe.

### Command options

```bash
# Scan only pub/media/wysiwyg and create at most 100 new jobs.
bin/magento image-optimizer:media:enqueue --path=wysiwyg --limit=100

# Fill the configured queue without an additional command limit.
bin/magento image-optimizer:media:enqueue --limit=0

# Include generated and temporary image directories.
bin/magento image-optimizer:media:enqueue --include-generated
```

`--path` must be relative to `pub/media`. Absolute paths, null bytes and traversal such as `../` are rejected.

By default, these generated or temporary directories are skipped:

- `.renditions`
- `cache`
- `captcha`
- `catalog/category/cache`
- `catalog/product/cache`
- `import`
- `tmp`
- `wysiwyg/.thumbs`
- any nested `.thumbs` directory

Only files with the extensions `.jpg`, `.jpeg`, `.png`, `.webp` and `.avif` are candidates during the scan. MIME type and provider support are still validated before a job is created.

## Queue lifecycle

Jobs are stored in `bp_gallery_image_optimizer_job`.

| Status | Meaning |
|---|---|
| `pending` | Waiting for the initial 60-second scheduling delay. |
| `processing` | Owned by the current worker. |
| `prepared` | The optimized file was validated and prepared for replacement. |
| `sync_pending` | The file was replaced and Media Gallery synchronization remains pending. |
| `retry` | Waiting for a transient retry or the next Tinify quota period. |
| `completed` | Optimization and Media Gallery synchronization finished. |
| `failed` | All allowed attempts ended or a permanent error occurred. |
| `discarded` | The source disappeared, changed, moved without a known reference, or the module was disabled. |

Transient provider and synchronization failures use up to three attempts, with retry delays of 5 and 15 minutes. Product images moved out of temporary media directories are resolved by content hash before processing.

Completed rows are intentionally preserved as an optimization registry. When the file contents change, the new SHA-256 hash allows a new job to be created.

## Admin queue grid

**System > Tools > Image Optimizer Queue** lists every job in `bp_gallery_image_optimizer_job`,
with filters, sorting and paging.

"Run now" (per row or as a mass action, including "Select All" with the current filters) never
processes images inside the Admin request. It only changes the queue, and the next cron run
processes the jobs:

| Current status | Effect |
| --- | --- |
| `pending`, `retry` | Moved to the front of the queue (`next_attempt_at` is cleared). |
| `failed` | Reopened as `pending` with attempts reset. Skipped if another active job already covers the same file and content. |
| `processing`, `prepared`, `sync_pending`, `completed`, `discarded` | Skipped. |

The actions are refused while the module is disabled, because disabled processing discards jobs.

ACL resources:

- `Pelaquin_GalleryImageOptimizer::jobs` — view the grid.
- `Pelaquin_GalleryImageOptimizer::jobs_run` — run jobs.

The grid depends on the Magento cron (see **Magento cron**). Without cron, run
`bin/magento image-optimizer:jobs:process` manually.

## Tinify quota handling

Tinify returns the current monthly compression count after a successful request. The module exposes two modes:

- **Monthly Compression Limit = 0:** rely on the limit enforced by the Tinify account.
- **Monthly Compression Limit > 0:** defer remaining Tinify jobs when `Compression-Count` reaches the configured value.

When Tinify returns an `AccountError` for a reached monthly quota, the current job and other Tinify jobs are deferred until `00:05 UTC` on the first day of the next calendar month. This quota wait does not consume one of the three processing attempts.

Temporary rate limits that are not reported as an account quota continue to use the normal retry delays.

## Safety and data handling

- The original image is not replaced until the provider response passes MIME, size and dimension checks.
- The current original SHA-256 hash must match the scheduled hash immediately before replacement.
- Provider downloads are streamed into a temporary file with a strict byte limit.
- Tinify output URLs must use HTTPS, port 443 and the `api.tinify.com/output/` path.
- Redirect following is disabled.
- TLS peer and hostname verification are enabled.
- The API key is stored through Magento's encrypted configuration backend.
- The module does not log image payloads. Sensitive fields are redacted, while control characters are removed and remaining strings are length-limited.
- The job table stores paths, hashes, state and sanitized errors; it does not store image contents or credentials.

Image contents are sent to Tinify when that provider is selected. Review Tinify's privacy and data-processing terms before enabling the integration in environments with regulated or sensitive media.

## Media storage limitation

The current implementation supports only local filesystem media storage. When Magento Remote Storage is enabled, the Admin upload is preserved but the module refuses to schedule optimization because it cannot guarantee local atomic replacement and checksum validation.

Do not enable the module with S3 or another remote media backend unless a storage-aware replacement implementation is added.

## Logs and diagnostics

Module logs are written to:

```text
var/log/image_optimizer.log
```

Inspect recent queue state with a read-only query:

```sql
SELECT
    job_id,
    file_path,
    provider_code,
    status,
    attempts,
    next_attempt_at,
    last_error_category,
    last_error_message,
    updated_at
FROM bp_gallery_image_optimizer_job
ORDER BY job_id DESC
LIMIT 50;
```

### Image saved but no job was created

Check:

1. The module and **Enabled** configuration are active.
2. The selected file is inside `pub/media`.
3. The MIME type is supported.
4. Input bytes and pixels are within the configured limits.
5. The queue has not reached **Maximum Pending Jobs**.
6. `remote_storage/driver` is `file`.

### Jobs remain pending

Check Magento cron and then run one controlled batch:

```bash
bin/magento cron:run --group=default
bin/magento image-optimizer:jobs:process
```

Also inspect `next_attempt_at`. New jobs wait approximately one minute, transient failures wait 5 or 15 minutes, and monthly quota jobs wait until the next calendar month.

### Authentication failure

Save the Tinify API key again under the same configuration scope used by the job. The log reports category `authentication` without recording the credential.

### Queue full during a media scan

Allow cron to complete jobs and execute `image-optimizer:media:enqueue` again. The completed-hash registry prevents already optimized files from being compressed a second time.

### Media Gallery synchronization failure

The optimized file remains in place and the job enters `sync_pending`. The next worker retries synchronization without sending the image to Tinify again.

## Adding another provider

Implement:

```php
Pelaquin\GalleryImageOptimizer\Api\ImageOptimizationProviderInterface
```

Register the provider in the pool using the same code returned by `getCode()`:

```xml
<type name="Pelaquin\GalleryImageOptimizer\Model\Provider\Pool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="example" xsi:type="object">Vendor\Module\Model\Provider\Example</item>
        </argument>
    </arguments>
</type>
```

Provider requirements:

- accept the source bytes, MIME type, timeout and optional Store View ID;
- return an `OptimizationResultInterface` instance;
- never write directly to the original file;
- return the same MIME type and dimensions unless the core module is explicitly extended to support conversion;
- classify errors with `ImageOptimizerException` when retry behavior matters;
- never log credentials or image contents.

The provider automatically appears in the Admin source model after registration. Provider-specific configuration remains the responsibility of the extension that registers it.

## Migration from the legacy Hibrido module

During the first `setup:upgrade`, idempotent Data Patches copy available values from `image_optimizer/*` to `bp_gallery_image_optimizer/*`, including the encrypted Tinify key, limits, quota and queue configuration.

Active `pending`, `retry` and `processing` rows from `hibrido_image_optimizer_job` are copied to `bp_gallery_image_optimizer_job`. Legacy `processing` jobs become `retry` jobs without retaining an old lock.

The migration does not delete legacy configuration or the legacy table.

## Uninstallation

For a Composer installation:

```bash
bin/magento module:disable Pelaquin_GalleryImageOptimizer
composer remove pelaquin/module-gallery-image-optimizer
bin/magento setup:upgrade
bin/magento cache:flush
```

For a manual installation, disable the module before removing `app/code/Pelaquin/GalleryImageOptimizer`, then run `setup:upgrade` and clear the cache.

Magento does not automatically delete module configuration or historical job data when a module is disabled or its code is removed. Review and back up that data before performing any manual database cleanup.

## Development and validation

Run unit tests from the Magento root:

```bash
vendor/bin/phpunit --no-extensions \
    -c dev/tests/unit/phpunit.xml.dist \
    app/code/Pelaquin/GalleryImageOptimizer/Test/Unit
```

Useful static checks:

```bash
find app/code/Pelaquin/GalleryImageOptimizer -name '*.php' -print0 \
    | xargs -0 -n1 php -l

vendor/bin/phpcs --standard=Magento2 \
    app/code/Pelaquin/GalleryImageOptimizer

bin/magento setup:di:compile
```

Before submitting a change, test at least:

- JPEG and PNG uploads through Page Builder or WYSIWYG;
- WebP and AVIF when supported by the Magento image adapter;
- a source larger than the configured byte or pixel limit;
- invalid and missing API keys;
- temporary Tinify unavailability and retry behavior;
- monthly quota deferral;
- interruption after file replacement and before Media Gallery synchronization;
- product images moved from temporary to final paths;
- repeated media scans and completed-hash deduplication;
- remote storage rejection without upload loss.

## Contributing

Issues and pull requests are welcome at the [GitHub repository](https://github.com/https-pelaquin/magento2-gallery-image-optimizer).

Keep provider-specific code behind `ImageOptimizationProviderInterface`, preserve the original image on failure, and include tests for queue-state changes.

## License

Released under the [MIT License](LICENSE).

Tinify, TinyPNG and TinyJPG are trademarks of their respective owners. This project is not affiliated with or endorsed by Tinify.
