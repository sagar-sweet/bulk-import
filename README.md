# Bulk Product Import Service 

**Bulk Product Import** is a lightweight Laravel application that provides:

- Chunked, resumable file uploads (suitable for large images/files) 
- Server-side image processing (multiple variants and JPEG conversion) 
- Backgrounded CSV-based product imports using queued jobs (robust upserts) 
- Import tracking and validation reporting 

---

## Key Features

- Resumable chunked uploads with integrity (SHA-256) verification
- Automatic image variant generation (256, 512, 1024 px) and JPEG output
- CSV import pipeline using `league/csv` with validation and duplicate handling
- Background processing via Laravel queues (jobs, workers)


## Tech Stack & Requirements

- PHP ^8.2
- Laravel ^12
- SQLite (default for local), MySQL/Postgres supported via configuration
- Composer & NPM (for frontend build and dev scripts)
- PHP extensions: GD or Imagick (for Intervention Image)

Key packages:
- intervention/image
- league/csv


## Quick Start (Local)

1. Clone the repository

```bash
git clone https://github.com/<your-username>/<repo>.git
cd <repo>
```

2. Install PHP dependencies

```bash
composer install
```

3. Create `.env` from the example and generate an app key

```bash
cp .env.example .env
php artisan key:generate
```

4. Configure the database in `.env` (SQLite example)

```env
DB_CONNECTION=sqlite
DB_DATABASE=./database/database.sqlite
```

You can create the SQLite file with:

```bash
touch database/database.sqlite
```

**Or, use MySQL (example)** — update your `.env` with the following values:

```env
# MySQL example
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bulk_new
DB_USERNAME=bulk_user
DB_PASSWORD=secure_password
```

Create the database and user (example SQL is available in `scripts/create-mysql-db.sql`):

```sql
-- Run as a MySQL administrative user
CREATE DATABASE bulk_new CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'bulk_user'@'localhost' IDENTIFIED BY 'secure_password';
GRANT ALL PRIVILEGES ON bulk_new.* TO 'bulk_user'@'localhost';
FLUSH PRIVILEGES;
```

Ensure PHP's `pdo_mysql` extension is enabled (e.g. `php -m | grep pdo_mysql`), then run migrations:

```bash
php artisan migrate
```

5. Run migrations

```bash
php artisan migrate
```

6. Link storage (if serving images)

```bash
php artisan storage:link
```

7. Install node deps and build assets (optional)

```bash
npm install
npm run build
```

8. Run the app and a queue worker (for imports)

```bash
php artisan serve
php artisan queue:work --tries=3
```

Or use the provided composer script:

```bash
composer run dev
```


## API Endpoints

Uploads (chunked/resumable)

- Initialize upload: POST `/uploads/initialize`
  - Body: JSON
    - `filename` (string)
    - `total_size` (integer)
    - `checksum_sha256` (64-char hex)
    - `mime_type` (optional)

- Upload chunk: PUT `/uploads/{uploadId}/chunk`
  - Headers:
    - `Upload-Offset`: integer offset in bytes
    - `Content-Length`: chunk size
  - Body: raw chunk bytes

- Complete upload: POST `/uploads/{uploadId}/complete`

- Check upload status: GET `/uploads/{uploadId}/status`

- Cancel upload: DELETE `/uploads/{uploadId}`

Product imports

- POST `/products/import` (multipart form)
  - Field `csv_file` &ndash; CSV file (max ~50MB by default)
  - Queues a background job and returns an `import_id`

- Check import: GET `/imports/{id}` &ndash; returns status and summary


### Example: Initialize & Upload (curl)

```bash
# Initialize
curl -X POST http://localhost:8000/uploads/initialize \
  -H "Content-Type: application/json" \
  -d '{"filename":"image.jpg","total_size":12345,"checksum_sha256":"abcdef...64chars"}'

# Upload a chunk (offset 0)
curl -X PUT http://localhost:8000/uploads/UPLOAD_ID/chunk \
  -H "Upload-Offset: 0" \
  -H "Content-Type: application/octet-stream" \
  --data-binary @chunk.bin

# Complete
curl -X POST http://localhost:8000/uploads/UPLOAD_ID/complete

# Check status
curl http://localhost:8000/uploads/UPLOAD_ID/status
```


### Example: Queue a product import

```bash
curl -X POST http://localhost:8000/products/import \
  -F csv_file=@products.csv
```

Response includes `import_id`; check progress at `/imports/{id}`.


## CSV Format

Required CSV headers:

- `sku` (string, unique identifier, max 100 chars)
- `name` (string)
- `price_cents` (integer, cents)
- `description` (string)

Optional:
- `primary_upload_id` &ndash; attach an uploaded image (upload id returned from upload flow)

Sample CSV header row:

```csv
sku,name,price_cents,description,primary_upload_id
ABC123,Sample Product,1999,"A short description",<upload-id>
```

Validation notes:
- Missing required columns will abort the import and mark rows as invalid
- `price_cents` must be numeric
- Duplicate SKUs within a single file are counted and skipped (de-duplicated)


## Testing

Run the test suite:

```bash
php artisan test
# or
vendor/bin/phpunit
```

Run specific test cases:

```bash
php artisan test --filter=ProductImportUpsertTest
php artisan test --filter=ImageProcessingServiceTest
```

Generate sample data:

```bash
# Generate 10,000 product rows (CSV saved to storage/app/imports/)
php artisan generate:products-csv 10000

# Generate 500 mock images (images saved to storage/app/mock-images/)
php artisan generate:mock-images 500
```

The repo includes unit tests for image processing and product import behaviors.


## Troubleshooting & Notes

- Check Laravel logs in `storage/logs/laravel.log` for details
- Common errors:
  - "Checksum mismatch" &ndash; ensure the SHA-256 checksum matches the uploaded file
  - "Offset mismatch" &ndash; ensure chunk offsets are correct and sequential
- For production: use a persistent queue driver (Redis, database) and a process manager (Supervisor / systemd) to run `php artisan queue:work`


## Contributing 

Contributions are welcome. Please:

1. Fork the repository
2. Make a feature branch
3. Add tests for new behavior
4. Open a pull request with a clear description

Please follow `composer test` and `composer run dev` checks where relevant.


## License

This project is licensed under the **MIT License**. See the `LICENSE` file for details.

---

If you'd like, I can add a sample `products.csv` in the `resources/` folder and example curl scripts in a `scripts/` folder. Would you like that? 
