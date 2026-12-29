import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { z } from 'zod';
import { UnionApiClient } from './apiClient.js';

function formatToolResult(data: unknown) {
  return {
    content: [
      {
        type: 'text' as const,
        text: JSON.stringify(data, null, 2),
      },
    ],
  };
}

function formatToolError(error: unknown) {
  const message = error instanceof Error ? error.message : String(error);
  return {
    isError: true,
    content: [
      {
        type: 'text' as const,
        text: `Error: ${message}`,
      },
    ],
  };
}

export function createUnionMcpServer(apiClient: UnionApiClient): McpServer {
  const server = new McpServer({
    name: 'cashless-union-mcp',
    version: '1.0.0',
  });

  // 1. List Certificate Types
  server.tool(
    'get_certificate_types',
    'List all available Union Parishad certificate types (e.g., nagorik, trade, warish, character) and their Bangla/English names.',
    {
      union_id: z.number().int().positive().optional().describe('Optional Union ID to filter application counts.'),
    },
    async ({ union_id }) => {
      try {
        const res = await apiClient.request('/api/mcp/certificate-types', {
          query: { union_id },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 2. Submit Certificate Application
  server.tool(
    'submit_certificate_application',
    'Submit a new Union Parishad certificate application. IMPORTANT: Before calling this tool, always summarize all collected applicant details and ask the user to confirm.',
    {
      certificate_type: z.string().min(1).describe('Certificate slug, e.g. "nagorik", "trade", "warish", "character". Call get_certificate_types first if unsure.'),
      union_code: z.string().min(1).describe('Union code where the application is being submitted.'),
      name_bn: z.string().optional().describe('Applicant full name in Bangla.'),
      name_en: z.string().optional().describe('Applicant full name in English.'),
      father_name_bn: z.string().optional().describe('Father name in Bangla.'),
      father_name_en: z.string().optional().describe('Father name in English.'),
      mother_name_bn: z.string().optional().describe('Mother name in Bangla.'),
      mother_name_en: z.string().optional().describe('Mother name in English.'),
      nid: z.string().optional().describe('National ID number (10, 13, or 17 digits).'),
      birth_id: z.string().optional().describe('Birth Registration number (17 digits).'),
      passport_no: z.string().optional().describe('Passport number if applicable.'),
      birth_date: z.string().optional().describe('Date of birth (YYYY-MM-DD).'),
      gender: z.string().optional().describe('Gender (e.g. male, female, other).'),
      applicant_phone: z.string().optional().describe('Applicant mobile number.'),
      religion: z.string().optional().describe('Religion.'),
      marital_status: z.string().optional().describe('Marital status.'),
      occupation: z.string().optional().describe('Occupation.'),
      present_ward_no: z.string().optional().describe('Present address ward number.'),
      present_village_bn: z.string().optional().describe('Present village/area in Bangla.'),
      present_village_en: z.string().optional().describe('Present village/area in English.'),
      present_postoffice_bn: z.string().optional().describe('Present post office in Bangla.'),
      present_upazila_bn: z.string().optional().describe('Present upazila in Bangla.'),
      present_district_bn: z.string().optional().describe('Present district in Bangla.'),
      permanent_ward_no: z.string().optional().describe('Permanent address ward number.'),
      permanent_village_bn: z.string().optional().describe('Permanent village/area in Bangla.'),
      permanent_village_en: z.string().optional().describe('Permanent village/area in English.'),
      permanent_postoffice_bn: z.string().optional().describe('Permanent post office in Bangla.'),
      permanent_upazila_bn: z.string().optional().describe('Permanent upazila in Bangla.'),
      permanent_district_bn: z.string().optional().describe('Permanent district in Bangla.'),
      extra_data: z.record(z.unknown()).optional().describe('Any certificate-specific extra fields as key-value pairs.'),
    },
    async ({ certificate_type, ...payload }) => {
      try {
        const res = await apiClient.request(
          `/api/mcp/applications/${encodeURIComponent(certificate_type)}/apply`,
          {
            method: 'POST',
            body: payload,
          }
        );
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 3. Check Application Status
  server.tool(
    'check_application_status',
    'Check the current status of a certificate application by application_id (tracking number), sonod_number, or applicant identifier (NID/phone/name).',
    {
      application_id: z.string().optional().describe('Application tracking ID.'),
      sonod_number: z.string().optional().describe('Issued certificate (Sonod) number.'),
      identifier: z.string().optional().describe('Fallback search term such as NID, phone, or applicant name.'),
      certificate_type: z.string().optional().describe('Optional certificate type slug.'),
      union_id: z.number().int().positive().optional().describe('Optional Union ID.'),
    },
    async ({ application_id, sonod_number, identifier, certificate_type, union_id }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/status', {
          query: {
            application_id,
            sonod_number,
            identifier,
            certificate_type,
            union_id,
          },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 4. Get Signed Certificate Download Link
  server.tool(
    'get_certificate_download_link',
    'Generate a time-limited, signed PDF download URL for an approved certificate. Present the returned download_url as a clickable link to the user.',
    {
      application_id: z.string().optional().describe('Application tracking ID.'),
      sonod_number: z.string().optional().describe('Issued certificate (Sonod) number.'),
      certificate_type: z.string().optional().describe('Optional certificate type slug.'),
      lang: z.enum(['bangla', 'english']).default('bangla').describe('Certificate language: "bangla" or "english".'),
    },
    async ({ application_id, sonod_number, certificate_type, lang }) => {
      try {
        const res = await apiClient.request('/api/mcp/certificates/download-link', {
          query: {
            application_id,
            sonod_number,
            certificate_type,
            lang,
          },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 5. List/Search Unions
  server.tool(
    'list_unions',
    'List or search Union Parishads. Use this to find union_id/union_code before submitting an application. Supports search by name/code and filters by district/upazila/status.',
    {
      search: z.string().optional().describe('Search term (union name, union code, upazila, district, etc.).'),
      district: z.string().optional().describe('Filter by district name (English).'),
      upazila: z.string().optional().describe('Filter by upazila name (English).'),
      union_code: z.string().optional().describe('Exact/partial union code to match.'),
      status: z.enum(['0', '1']).optional().describe('Filter by active status: 1=active, 0=inactive.'),
      page: z.number().int().positive().optional().describe('Page number (default 1).'),
      limit: z.number().int().positive().max(50).optional().describe('Results per page (default 10, max 50).'),
    },
    async ({ search, district, upazila, union_code, status, page, limit }) => {
      try {
        const res = await apiClient.request('/api/mcp/unions', {
          query: { search, district, upazila, union_code, status, page, limit },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 6. Resolve Union From Address
  server.tool(
    'resolve_union_from_address',
    'Resolve the most likely Union Parishad (union_code/union_id) from address parts such as district, upazila, union name, post office, or village/ward. Use before submitting an application when union_code is unknown.',
    {
      district: z.string().optional().describe('District name (Bangla or English).'),
      upazila: z.string().optional().describe('Upazila name (Bangla or English).'),
      union_name: z.string().optional().describe('Union name (Bangla or English).'),
      union_code: z.string().optional().describe('Union code if known.'),
      post_office: z.string().optional().describe('Post office name (Bangla or English).'),
      village: z.string().optional().describe('Village/area name (optional hint).'),
      ward_no: z.string().optional().describe('Ward number (optional hint).'),
      limit: z.number().int().positive().max(20).optional().describe('Max matches to return (default 10).'),
    },
    async ({ district, upazila, union_name, union_code, post_office, village, ward_no, limit }) => {
      try {
        const res = await apiClient.request('/api/mcp/unions/resolve', {
          query: { district, upazila, union_name, union_code, post_office, village, ward_no, limit },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 7. Submit Warish (Succession) Certificate Application
  server.tool(
    'submit_warish_application',
    'Submit a Warish (succession/inheritance) certificate application with heir/member list. IMPORTANT: Before calling this tool, summarize applicant details and all members, then ask the user to confirm.',
    {
      union_code: z.string().min(1).describe('Union code where the application is being submitted.'),
      name_bn: z.string().optional().describe('Deceased/applicant full name in Bangla.'),
      name_en: z.string().optional().describe('Deceased/applicant full name in English.'),
      father_name_bn: z.string().optional().describe('Father name in Bangla.'),
      father_name_en: z.string().optional().describe('Father name in English.'),
      mother_name_bn: z.string().optional().describe('Mother name in Bangla.'),
      mother_name_en: z.string().optional().describe('Mother name in English.'),
      nid: z.string().optional().describe('National ID number (10, 13, or 17 digits).'),
      birth_id: z.string().optional().describe('Birth Registration number (17 digits).'),
      birth_date: z.string().optional().describe('Date of birth (YYYY-MM-DD).'),
      gender: z.string().optional().describe('Gender (male, female, other).'),
      applicant_phone: z.string().optional().describe('Applicant mobile number.'),
      religion: z.string().optional().describe('Religion.'),
      marital_status: z.string().optional().describe('Marital status.'),
      present_ward_no: z.string().optional().describe('Present address ward number.'),
      present_village_bn: z.string().optional().describe('Present village/area in Bangla.'),
      present_village_en: z.string().optional().describe('Present village/area in English.'),
      present_postoffice_bn: z.string().optional().describe('Present post office in Bangla.'),
      present_upazila_bn: z.string().optional().describe('Present upazila in Bangla.'),
      present_district_bn: z.string().optional().describe('Present district in Bangla.'),
      permanent_ward_no: z.string().optional().describe('Permanent address ward number.'),
      permanent_village_bn: z.string().optional().describe('Permanent village/area in Bangla.'),
      permanent_village_en: z.string().optional().describe('Permanent village/area in English.'),
      permanent_postoffice_bn: z.string().optional().describe('Permanent post office in Bangla.'),
      permanent_upazila_bn: z.string().optional().describe('Permanent upazila in Bangla.'),
      permanent_district_bn: z.string().optional().describe('Permanent district in Bangla.'),
      members: z.array(z.object({
        serial_no: z.number().int().positive().optional().describe('Serial number.'),
        name_bn: z.string().min(1).describe('Heir name in Bangla.'),
        name_en: z.string().optional().describe('Heir name in English.'),
        relation: z.string().min(1).describe('Relation to deceased (e.g., son, daughter, wife, husband).'),
        birth_date: z.string().optional().describe('Birth date (YYYY-MM-DD) or age text.'),
        nid: z.string().optional().describe('Heir NID/birth registration number.'),
        marital_status: z.string().optional().describe('Marital status.'),
        is_alive: z.boolean().optional().describe('Whether heir is alive (true=alive, false=dead).'),
        percentage: z.number().optional().describe('Inheritance percentage/share if applicable.'),
      })).min(1).describe('List of heirs/warish members.'),
      extra_data: z.record(z.unknown()).optional().describe('Any extra certificate-specific fields.'),
    },
    async ({ members, ...payload }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/warish/apply', {
          method: 'POST',
          body: { ...payload, members },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 8. Get Full Application Details
  server.tool(
    'get_application_details',
    'Get full details of a certificate application by application_id or sonod_number (includes applicant, addresses, certificate info, and warish members when applicable).',
    {
      application_id: z.string().optional().describe('Application tracking ID.'),
      sonod_number: z.string().optional().describe('Issued certificate (Sonod) number.'),
      certificate_type: z.string().optional().describe('Optional certificate type slug.'),
      union_id: z.number().int().positive().optional().describe('Optional Union ID.'),
    },
    async ({ application_id, sonod_number, certificate_type, union_id }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/details', {
          query: { application_id, sonod_number, certificate_type, union_id },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 9. List Applications By Identifier
  server.tool(
    'list_applications_by_identifier',
    'Search/list certificate applications by phone/NID/name/application ID with pagination. Useful when a citizen does not know the exact tracking number.',
    {
      identifier: z.string().min(1).describe('Search term: phone number, NID, birth ID, passport, application ID, sonod number, or applicant name.'),
      certificate_type: z.string().optional().describe('Optional certificate type slug filter.'),
      union_id: z.number().int().positive().optional().describe('Optional Union ID filter.'),
      status: z.string().optional().describe('Optional status filter (e.g., Pending, Approved, Rejected, On Hold, Active).'),
      page: z.number().int().positive().optional().describe('Page number (default 1).'),
      limit: z.number().int().positive().max(50).optional().describe('Results per page (default 10, max 50).'),
    },
    async ({ identifier, certificate_type, union_id, status, page, limit }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/search', {
          query: { identifier, certificate_type, union_id, status, page, limit },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 10. Get Union Details
  server.tool(
    'get_union_details',
    'Get full details of a single Union Parishad by union_id or union_code (names, administrative area, address, contacts, coordinates, active status).',
    {
      union_id: z.number().int().positive().optional().describe('Union ID.'),
      union_code: z.string().optional().describe('Union code (used when union_id is absent).'),
    },
    async ({ union_id, union_code }) => {
      try {
        const res = await apiClient.request('/api/mcp/unions/details', {
          query: { union_id, union_code },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 11. List Applications (superadmin overview)
  server.tool(
    'list_applications',
    'List certificate applications with optional union/certificate-type/status filters and pagination (superadmin overview; use list_applications_by_identifier for citizen identifier search).',
    {
      union_id: z.number().int().positive().optional().describe('Optional Union ID filter.'),
      certificate_type: z.string().optional().describe('Optional certificate type slug filter.'),
      status: z.string().optional().describe('Optional status filter (e.g., Pending, Approved, Rejected, On Hold).'),
      search: z.string().optional().describe('Optional free-text search term.'),
      page: z.number().int().positive().optional().describe('Page number (default 1).'),
      limit: z.number().int().positive().max(50).optional().describe('Results per page (default 10, max 50).'),
    },
    async ({ union_id, certificate_type, status, search, page, limit }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/list', {
          query: { union_id, certificate_type, status, search, page, limit },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 12. Dashboard Statistics
  server.tool(
    'get_dashboard_stats',
    'Aggregate application statistics: total count, counts by status, and counts by certificate type.',
    {},
    async () => {
      try {
        const res = await apiClient.request('/api/mcp/dashboard/stats');
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // 13. Review Application (superadmin approve/reject)
  server.tool(
    'review_application',
    'Superadmin review action on a certificate application: approve or reject with a mandatory reason (persisted to the approval audit trail). IMPORTANT: confirm the application, action, and reason with the user before calling.',
    {
      application_id: z.string().min(1).describe('Application tracking ID to review.'),
      action: z.enum(['approve', 'reject']).describe('Review action.'),
      reason: z.string().min(3).describe('Mandatory reason/note (min 3 chars), stored in the audit trail.'),
      approval_date: z.string().optional().describe('Approval date (YYYY-MM-DD or DD-MM-YYYY); defaults to today. Approve only.'),
      fiscal_year: z.string().optional().describe('Trade only: fiscal year (required for trade approvals).'),
      ownership_type_id: z.number().int().positive().optional().describe('Trade only: ownership type ID.'),
      business_type_id: z.number().int().positive().optional().describe('Trade only: business type ID.'),
    },
    async ({ application_id, action, reason, approval_date, fiscal_year, ownership_type_id, business_type_id }) => {
      try {
        const res = await apiClient.request('/api/mcp/applications/review', {
          method: 'POST',
          body: { application_id, action, reason, approval_date, fiscal_year, ownership_type_id, business_type_id },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  // Local birth registration records (same backend BirthService as frontend)
  server.tool(
    'list_birth_records',
    'Search/list local birth_applications records using the same dataset as the CashLessUnionSoft frontend. Superadmin-only.',
    {
      search: z.string().optional().describe('Search registration number, name, parent names, office or address.'),
      limit: z.number().int().positive().max(100).optional().describe('Page size (default 50, max 100).'),
      offset: z.number().int().nonnegative().optional().describe('Zero-based result offset.'),
    },
    async ({ search, limit, offset }) => {
      try {
        const res = await apiClient.request('/api/mcp/births', { query: { search, limit, offset } });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'get_birth_record',
    'Get one local birth registration record by ID. Internal BDRIS verification secrets are excluded. Superadmin-only.',
    { id: z.number().int().positive().describe('Birth record ID.') },
    async ({ id }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/details', { query: { id } });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'get_birth_pdf_download_link',
    'Generate a short-lived HMAC-signed PDF download URL for one local birth registration record. Present the returned URL as a link. The URL is bound to the record ID and expires in 60–3600 seconds. Superadmin-only.',
    { id: z.number().int().positive().describe('Birth record ID.') },
    async ({ id }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/pdf-link', { query: { id } });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'get_birth_office_address_options',
    'Fetch birth-form office/address options from the database: geo_location cascade (district=1, upazila=2, union=3) for registrar-office fields, permanent-address suggestions (q, min 2 chars), and the frontend country list. Superadmin-only.',
    {
      geo_order: z.number().int().min(1).max(3).optional().describe('Geo level: 1=district, 2=upazila, 3=union. Omit to skip geo lookup. parent_geo_id is required for geo_order 2 and 3.'),
      parent_geo_id: z.number().int().nonnegative().optional().describe('Parent geo_location id. Required (>0) for geo_order 2/3; 0 only for geo_order 1.'),
      q: z.string().optional().describe('Address search text, min 2 chars.'),
    },
    async ({ geo_order, parent_geo_id, q }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/office-address-options', { query: { geo_order, parent_geo_id, q } });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'create_birth_record',
    'Create a local birth registration record using the same BirthService and validation as the frontend. Show the complete record data and obtain explicit user confirmation before calling. Superadmin-only.',
    { record: z.record(z.unknown()).describe('Birth record fields. name_bn and birth_date are required.') },
    async ({ record }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/create', { method: 'POST', body: record });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'update_birth_record',
    'Update a local birth registration record using the same BirthService as the frontend. Show the record ID and complete proposed changes and obtain explicit confirmation before calling. Superadmin-only.',
    {
      id: z.number().int().positive().describe('Birth record ID.'),
      record: z.record(z.unknown()).describe('Replacement record fields; name_bn and birth_date are required by the current service.'),
    },
    async ({ id, record }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/update', {
          method: 'POST',
          body: { ...record, id },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  server.tool(
    'delete_birth_record',
    'Permanently delete a local birth record. Irreversible: call only after the user explicitly confirms deletion of this exact record. confirmation must equal DELETE. Superadmin-only.',
    {
      id: z.number().int().positive().describe('Birth record ID.'),
      confirmation: z.literal('DELETE').describe('Exact confirmation phrase after user approval.'),
    },
    async ({ id, confirmation }) => {
      try {
        const res = await apiClient.request('/api/mcp/births/delete', {
          method: 'POST',
          body: { id, confirmation },
        });
        return formatToolResult(res.data ?? res);
      } catch (err) {
        return formatToolError(err);
      }
    }
  );

  return server;
}
