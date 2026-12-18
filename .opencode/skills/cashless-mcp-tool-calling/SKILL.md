---
name: CashLessUnionSoft MCP Tool Calling
description: Call CashLessUnionSoft MCP tools safely for union/certificate lookup, application submission, status checks, and admin review workflows.
---

## Scope
Use this skill when working with the CashLessUnionSoft MCP server (production: `https://lgdhaka.co/mcp`, health: `https://lgdhaka.co/api/mcp/health`).

## Auth / access
- MCP endpoints require auth. Unauthorized requests return JSON 401.
- Allowed session roles for MCP OAuth/session: Superadmin/Admin (role_id <= 2) as configured.
- `MCP_API_TOKEN` is a privileged deployment credential; never print or commit it.
- OAuth clients must be registered (redirect URI must match exactly).

## Safe calling rules
1. Read-only first: use lookup/list/status tools before write tools.
2. For write tools (`submit_*`, `update_application_draft`, `review_application`, `approve_application`, `reject_application`, `set_sonod_number`, bulk submit), summarize payload/action and get explicit user confirmation before calling.
3. Never fabricate union codes, IDs, sonod numbers, or applicant data. Resolve with tools.
4. Do not expose secrets, tokens, or personal data in logs/reports.

## Common workflows

### Union selection (address -> union)
- Call `resolve_union_from_address` with district/upazila/union_name/post_office (and village/ward hints if available).
- If multiple matches: show `suggestions[]` and ask user to select the correct union. Confirm selected `union_code` before submit.

### Application status / details
- `check_application_status` or `bulk_application_status_check` for status.
- `get_application_details` for full record.
- `list_applications_by_phone_or_nid` / `list_applications_by_identifier` for citizen lookup.

### Certificate submission
- Before submit: collect required fields; run `validate_application_payload` (dry-run) when useful.
- Confirm with user (show summary) before calling submit tools.
- Tools: `submit_certificate_application` (generic), `submit_trade_license_application`, `submit_character_certificate_application`, `submit_family_certificate_application`, `submit_warish_application`, `submit_warish_applications_bulk`.
- For trade: use `list_business_types` / `list_ownership_types` to pick IDs.
- For warish/family bulk or member-heavy input: `bulk_warish_member_import_preview` before submit.

### Admin review (superadmin/admin only)
- Use `get_application_details` first.
- `approve_application` / `reject_application` / `review_application` require reason and explicit confirmation.
- Trade approvals may require fiscal_year/ownership_type_id/business_type_id.

## Error handling
- Validation errors: fix missing/invalid fields (union_code, name, certificate_type, members).
- Enum issues: resident accepts permanent/temporary (Bangla variants normalized in MCP path); marital_status normalized in MCP path.
- `Tool execution failed: ...` means server-side execution error; inspect message and fix MCP-only path first.
- After MCP code changes, run PHP syntax checks and relevant tests; deploy via approved workflow only.
