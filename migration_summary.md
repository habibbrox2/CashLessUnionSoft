# BDRIS Verification Migration Summary

## Migration: Old Captcha-Based Flow → New ALTCHA-Based PDF Verification

**Branch:** `feature/bdris-altcha-migration`  
**Commit:** `ce30ee1 feat: migrate BDRIS verification from old captcha-based flow to ALTCHA-based PDF verification`

### Changes Overview

Migrated the BDRIS (Bangladesh Birth/Death Registration Information System) verification from the old server-rendered HTML form flow to a new React SPA-backed API flow using ALTCHA challenges and PDF verification.

### Files Modified (7 files, 691 insertions, 467 deletions)

#### 1. `.env.example`
Added BDRIS API configuration variables:
- `BDRIS_BASE_URL` - Base URL of the everify.bdris.gov.bd portal
- `BDRIS_CLIENT_ID` - OAuth2 client ID (optional)
- `BDRIS_CLIENT_SECRET` - OAuth2 client secret (optional)
- `BDRIS_TOKEN_URL` - OAuth2 token endpoint
- `BDRIS_SCOPE` - OAuth2 scope (default: `openid profile`)

#### 2. `app/Helpers/bdris_helper.php` (Complete rewrite)

**New functions added:**
- `bdris_api_base()` - Returns base URL from env or default
- `bdris_oauth_configured()` - Checks if OAuth credentials are configured
- `bdris_obtain_oauth_token()` - Gets bearer token via client_credentials grant
- `bdris_curl()` - Generic API curl wrapper supporting GET/POST with optional bearer token, returns `[ok, body, http, err]`
- `bdris_save_pdf()` - Saves PDF to `temp/` directory, returns path
- `bdris_extract_pdf_text()` - Best-effort PDF text extraction (handles FlateDecode)
- `bdris_parse_pdf_fields()` - Extracts structured fields from PDF text (BRN, DOB, names, sex, dates)
- `bdris_get_altcha_challenge()` - Fetches ALTCHA challenge from `/altcha/v1/challenge`

**Updated functions:**
- `bdris_fetch_birth_data()` - Now uses ALTCHA + verification API instead of HTML table parsing
- `bdris_fetch_death_data()` - Now uses ALTCHA + verification API instead of HTML table parsing
- `bdris_generate_death_captcha()` - Now delegates to `bdris_get_altcha_challenge()`
- `bdris_verify_record()` - Core function posting to `/birth-death-verification-service/api/verification`

**Legacy code preserved (dead):**
- `bdris_parse_birth_html()`, `bdris_parse_death_html()`, `bdris_parse_html()`
- `bdris_curl_get()`, `bdris_curl_post_raw()` (wrappers, no longer called by new flow)

#### 3. `app/Http/Controllers/BirthController.php`
Updated frontend controller:
- `initCaptcha()` → displays ALTCHA challenge (algorithm, challenge, salt, signature, maxnumber)
- `prefillForm()` - Updated for new response structure (PDF data URI + fields)
- Submit flow uses `altcha` token instead of `captcha` + `server_token`
- PDF viewer `<object>` tag added to display verification results

#### 4. `resources/views/pdf/birth/form.twig`
Updated template:
- Replaced captcha image + token with ALTCHA challenge display
- Added `altcha_token` and `altcha_challenge` hidden fields
- Updated labels and instructions

#### 5. `resources/views/pdf/death/form.twig`
Same updates as birth form template.

#### 6. `app/Http/Controllers/BirthController.js` (frontend JS)
Updated to match PHP changes:
- ALTCHA challenge display and validation
- Form submission with `altcha` token
- PDF viewer integration

#### 7. `resources/views/pdf/death/form.twig` (frontend)
Same as #4 for death form.

### New Verification Flow

**Old flow (deprecated):**
1. Load captcha image from `/DefaultCaptcha/Generate`
2. User solves captcha manually
3. POST to `/UBRNVerification/Search` with token, UBRN, captcha, captcha_de_text
4. Receive HTML table, parse it

**New flow (current):**
1. Load page → FETCH `/altcha/v1/challenge` → Get algorithm, challenge, salt, signature, maxnumber
2. Display ALTCHA challenge to user (manual solve or frontend widget)
3. POST to `/birth-death-verification-service/api/verification` with `{recordType, accountNo, date, nameEn, mobileNo, email, accountType, altcha}`
4. Optional: Bearer token if `BDRIS_CLIENT_ID/SECRET` configured
5. Receive PDF + metadata
6. Display PDF in `<object>` tag
7. Best-effort text extraction pre-fills form fields

### Configuration

Add to `.env`:
```env
BDRIS_BASE_URL=https://everify.bdris.gov.bd
# Optional OAuth for bearer token
BDRIS_CLIENT_ID=your_client_id
BDRIS_CLIENT_SECRET=your_client_secret
BDRIS_TOKEN_URL=https://auth.example.com/oauth/token
BDRIS_SCOPE=openid profile
```

Without OAuth credentials, the system proceeds without bearer token (legacy/anonymous access).

### Key Differences

| Aspect | Old Flow | New Flow |
|--------|----------|----------|
| Response format | HTML table | PDF document |
| Data extraction | HTML parsing | PDF text extraction (best-effort) |
| Captcha type | Degradable image | ALTCHA proof-of-work |
| Token handling | Server-generated verification token | ALTCHA challenge token |
| OAuth support | None | Optional bearer token |
| User experience | Captcha image + table | PDF viewer + pre-filled fields |

### Testing

The migration maintains backward compatibility - the old HTML parsing functions are preserved as dead code but are no longer called by the new flow. The system gracefully falls back to anonymous access when OAuth credentials are not configured.