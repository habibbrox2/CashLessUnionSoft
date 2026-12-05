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

  return server;
}
