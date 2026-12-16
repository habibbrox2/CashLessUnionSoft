# Changelog

## 1.2.1 (2026-12-17)

* MCP: all `/mcp` and `/api/mcp/*` routes now enforce superadmin-only access (`requireMcpAuth(..., true)`); session MCP tokens are issued only to logged-in superadmins (`role_id <= 1`); `/mcp/token` returns 401/403 before disclosing tokens (PR #29).
* MCP OAuth hardening: DCR redirect-URI validation + stale-client cleanup, consent page client info, `Cache-Control: no-store`/`Pragma: no-cache` on all MCP/OAuth JSON responses, `APP_URL` base-URL fallback, sanitized tool errors, `certificate_type` whitelist, `extra_data` JSON normalization, `MCP_SIGNING_SECRET` >= 32 chars, `Content-Type: application/json` validation on `/mcp` (PR #29).
* MCP: five new tools — `list_unions`, `resolve_union_from_address`, `submit_warish_application`, `get_application_details`, `list_applications_by_identifier` (12-tool registry) (PR #30).
* CI: PHPUnit unit tests run on every push/PR (PR #29).

## 1.2.0 (2026-12-05)

* Security audit remediations (auth/RBAC/union scoping, CSRF, upload validation, SSRF, TLS, session timeout, error sanitization).
* Unions module upgrade (additional fields, logo/stamp uploads, cascading multi-filter `/unions` page).
* Frontend bug fixes, XSS hardening, and WCAG accessibility improvements.

---

*The entries below are inherited from a vendored dependency (KnpLabs/snappy) and are retained for history.*

## 1.1.0

* Add bypass-proxy-for option added in 0.12.3 (see [#302](https://github.com/KnpLabs/snappy/pull/302))
* Fix symfony/process 4.2 deprecation notice (see [#331](https://github.com/KnpLabs/snappy/pull/331))
* Drop suppor for unmaintained PHP versions (5.6 and 7.0, see [#337](https://github.com/KnpLabs/snappy/pull/337)
* Drop support for unmaintained symfony/process versions (see [#337](https://github.com/KnpLabs/snappy/pull/337))
* Pass on error code in checkProcessStatus (see [#328](https://github.com/KnpLabs/snappy/pull/328))

Thanks to @joshpme, @drigani, @fbourigault, @NiR- and @leimd for their work.

## 1.0.4

* Support cache-dir for Image generation  (see [#297](https://github.com/KnpLabs/snappy/pull/297)).

Thank you @dimitrilahaye for their work.

## 1.0.3

* Add support to Symfony 4 ([#290](https://github.com/KnpLabs/snappy/pull/290))
* Use PHPUnit\Framework\TestCase instead of PHPUnit_Framework_TestCase ([#287](https://github.com/KnpLabs/snappy/pull/287))

Credits go to @michaelperrin and @carusogabriel.

## 1.0.2

*A BC break was introduced in v1.0.0: using objects castable to string with a cyclic dependency to the generator 
as option value would break `setOption()` / `setOptions()` methods.* 

* Use logger context rather than `var_export` to log option values (see [#283](https://github.com/KnpLabs/snappy/pull/283))

Credits go to: @barryvdh.

## 1.0.1

* Fix `Call to a member function debug() on null` logger (see [#270](https://github.com/KnpLabs/snappy/pull/270))

## 1.0.0

* Don't check if it's a file when the path is bigger than `PHP_MAXPATHLEN` (see [#224](https://github.com/KnpLabs/snappy/pull/224))
* Pass `image-dpi` and `image-quality` options as integer (see [#251](https://github.com/KnpLabs/snappy/pull/251))
* Improve documentation readability (see [#255](https://github.com/KnpLabs/snappy/pull/255))
* Add logging capabilities to generators (see [#264](https://github.com/KnpLabs/snappy/pull/264))
* Add some more frequent questions/issues to the FAQ (see [#263](https://github.com/KnpLabs/snappy/pull/263), [#265](https://github.com/KnpLabs/snappy/pull/265), [#266](https://github.com/KnpLabs/snappy/pull/266))

Credits go to: @wouterbulten, @martinssipenko, @Herz3h, @akovalyov, @NiR-.
