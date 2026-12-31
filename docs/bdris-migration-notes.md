# BDRIS Migration Notes

## 401 Unauthorized Error - Resolution

The `401 Unauthorized` error from the BDRIS verification API occurs when OAuth credentials are not configured. This is expected behavior - the system is designed to work in two modes:

### Mode 1: OAuth Authentication (Recommended)
Configure these in `.env`:
```env
BDRIS_CLIENT_ID=your_client_id
BDRIS_CLIENT_SECRET=your_client_secret
BDRIS_TOKEN_URL=https://auth.example.com/oauth/token
```

With these set, the system obtains a bearer token via `client_credentials` grant and includes it as `Authorization: Bearer <token>` in the verification request.

### Mode 2: Anonymous/Legacy Access (Fallback)
Leave `BDRIS_CLIENT_ID` and `BDRIS_CLIENT_SECRET` empty (default):
```env
BDRIS_CLIENT_ID=
BDRIS_CLIENT_SECRET=
```

The system will proceed without a bearer token. However, the BDRIS API may still reject anonymous requests, resulting in 401.

### How to Fix the 401 Error

**Option A: Configure OAuth credentials**
1. Register an application with the BDRIS/everify.bdris.gov.bd portal
2. Obtain `client_id` and `client_secret`
3. Set the `BDRIS_TOKEN_URL` (optional, defaults to base URL + `/auth/connect/token`)
4. Set `BDRIS_SCOPE` (optional, defaults to `openid profile`)

**Option B: Verify ALTCHA token flow**
1. Ensure the ALTCHA challenge is loaded (visit `/birth/bdris/init` or `/death/bdris/init`)
2. The user manually solves the ALTCHA challenge and copies the token
3. The token is sent in the POST body as `altcha=<token>`
4. The csrf_token is also sent (from the hidden form field)

### ALTCHA Token Workflow

1. **Load challenge**: Frontend fetches `/altcha/v1/challenge`
   - Returns: `{algorithm, challenge, salt, signature, maxnumber}`
   - Displayed on the form for the user to solve

2. **User solves**: The user manually solves the ALTCHA proof-of-work
   - The solved token is entered in the `altchaInput` field

3. **Submit form**: Frontend POSTs to `/death/bdris/submit` or `/birth/bdris/submit`
   - Body includes: `altcha=<user-solved-token>`, `csrf_token=<from-form>`, and other fields
   - Optional: other fields like `nameEn`, `mobileNo`, `email`, `accountType`

4. **Backend processes**: `bdris_verify_record()` receives the payload and ALTCHA token
   - Calls `bdris_curl()` to POST to `/birth-death-verification-service/api/verification`
   - If OAuth configured, includes `Authorization: Bearer <token>` header
   - Returns PDF + metadata

### RBAC Enforcement

The shared `$bdrisVerificationHandler` now includes RBAC checks:
```php
$bdrisVerificationHandler = function(string $recordType) use ($authService) {
    $authService->ensureCan($recordType === 'DEATH' ? 'manage_deaths' : 'manage_births');
    // ... rest of handler
};
```

This ensures only authorized users can access birth/death verification based on their role.

### Troubleshooting 401 Errors

1. **Check `.env` configuration**: Verify `BDRIS_CLIENT_ID` and `BDRIS_CLIENT_SECRET` are set correctly
2. **Verify ALTCHA token is sent**: Ensure the frontend is including `altcha` in the POST body
3. **Check CSRF token**: Ensure `csrf_token` is included from the form
4. **Test with OAuth**: Configure OAuth credentials for reliable authentication
5. **Review browser console**: Check for any JavaScript errors when loading the ALTCHA challenge

### Known Issues & Workarounds

- **Without OAuth**: The system gracefully degrades - if the API returns 401, the error message will be displayed to the user
- **ALTCHA challenge not loading**: Check network connectivity to `https://everify.bdris.gov.bd/altcha/v1/challenge`
- **Cookie issues**: The system uses `bdris_cookie_file()` to maintain cookies across requests