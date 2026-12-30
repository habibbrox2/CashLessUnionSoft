<?php
/**
 * app/Helpers/mcp_rpc.php
 *
 * Pure PHP Stateless JSON-RPC 2.0 handler for MCP (Model Context Protocol).
 * Enables deploying https://yourdomain.com/mcp directly on PHP shared hosting.
 */

if (!function_exists('getMcpToolDefinitions')) {
    /**
     * Return the MCP tool definitions with JSON Schema inputSchema.
     */
    function getMcpToolDefinitions(): array
    {
        return [
            [
                'name' => 'mcp_health_status',
                'description' => 'Check MCP server health/status (version, auth context, DB connectivity, server time, available tool count).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object)[],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_unions_with_addresses',
                'description' => 'List unions with their names, administrative areas, addresses, postcode, ward count, contact details, and coordinates.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object)[],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_geo_addresses',
                'description' => 'List geographic areas (divisions, districts, upazilas) with union counts and representative coordinates for MCP clients.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object)[],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_addresses',
                'description' => 'List all address records with village, post office, upazila, union, and district details.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object)[],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_fee_info',
                'description' => 'Get certificate/service fee information. Provide fee_name for one fee, or omit to list all fees.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'fee_name' => ['type' => 'string', 'description' => 'Optional fee name (e.g. nagorik, trade).'],
                    ],
                ],
            ],
            [
                'name' => 'list_birth_records',
                'description' => 'Search and list local birth registration records from the same birth_applications dataset used by the CashLessUnionSoft frontend. Superadmin-only. Returns a bounded list; search supports registration number, name, parents, office and address.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional search text.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Page size (default 50, max 100).'],
                        'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Zero-based result offset.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_birth_record',
                'description' => 'Get one local birth registration record by numeric record ID. Internal verification secrets are excluded. Superadmin-only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Birth record ID.'],
                    ],
                    'required' => ['id'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_birth_pdf_download_link',
                'description' => 'Generate a short-lived HMAC-signed PDF download URL for one local birth registration record. Superadmin-only; the URL is bound to the record ID and expires in 60–3600 seconds.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Birth record ID.'],
                    ],
                    'required' => ['id'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_birth_office_address_options',
                'description' => 'Fetch birth-form office and address option data from the database: geo_location cascade lists for district/upazila/union registrar offices (geo_order 1/2/3 with parent_geo_id), permanent-address autocomplete suggestions (q, min 2 chars), and the hard-coded country list used by the frontend. Use name_en/name_bn to fill district_office_*, upazila_office_*, union_office_* and country_*/district_* fields. Superadmin-only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'geo_order' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3, 'description' => 'Geo level: 1=district, 2=upazila, 3=union. Omit to skip geo lookup. parent_geo_id is required for geo_order 2 and 3.'],
                        'parent_geo_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Parent geo_location id for upazila/union lookup. Required (>0) when geo_order is 2 or 3; use 0 only for geo_order 1 (districts).'],
                        'q' => ['type' => 'string', 'description' => 'Address search text (min 2 chars) matching permanent_address_bn/en suggestions.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_birth_record',
                'description' => 'Create a local birth registration record using the same BirthService and field validation as the frontend. Before calling, show the complete record data to the user and obtain explicit confirmation. Superadmin-only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'record' => [
                            'type' => 'object',
                            'properties' => [
                                'registration_number' => ['type' => 'string'],
                                'date_of_registration' => ['type' => 'string', 'description' => 'Date; YYYY-MM-DD preferred.'],
                                'date_of_issuance' => ['type' => 'string', 'description' => 'Date; YYYY-MM-DD preferred.'],
                                'name_bn' => ['type' => 'string'],
                                'name_en' => ['type' => 'string'],
                                'sex' => ['type' => 'string', 'enum' => ['male', 'female', 'other']],
                                'birth_date' => ['type' => 'string', 'description' => 'Required date; YYYY-MM-DD preferred.'],
                                'father_name_bn' => ['type' => 'string'],
                                'father_name_en' => ['type' => 'string'],
                                'father_nationality_bn' => ['type' => 'string'],
                                'father_nationality_en' => ['type' => 'string'],
                                'mother_name_bn' => ['type' => 'string'],
                                'mother_name_en' => ['type' => 'string'],
                                'mother_nationality_bn' => ['type' => 'string'],
                                'mother_nationality_en' => ['type' => 'string'],
                                'district_office_bn' => ['type' => 'string'],
                                'district_office_en' => ['type' => 'string'],
                                'upazila_office_bn' => ['type' => 'string'],
                                'upazila_office_en' => ['type' => 'string'],
                                'union_office_bn' => ['type' => 'string'],
                                'union_office_en' => ['type' => 'string'],
                                'office_name_bn' => ['type' => 'string'],
                                'office_name_en' => ['type' => 'string'],
                                'country_bn' => ['type' => 'string'],
                                'country_en' => ['type' => 'string'],
                                'district_bn' => ['type' => 'string'],
                                'district_en' => ['type' => 'string'],
                                'permanent_address_bn' => ['type' => 'string'],
                                'permanent_address_en' => ['type' => 'string'],
                                'verify_key' => ['type' => 'string', 'description' => 'QR verification key (optional)'],
                                'verify_link' => ['type' => 'string', 'description' => 'QR verify link (optional)'],
                            ],
                            'required' => ['name_bn', 'birth_date'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'required' => ['record'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'update_birth_record',
                'description' => 'Update an existing local birth registration record using the same BirthService as the frontend. Before calling, show the record ID and all proposed field changes and obtain explicit confirmation. Superadmin-only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'minimum' => 1],
                        'record' => ['type' => 'object', 'description' => 'Fields to save; name_bn and birth_date are required by the current frontend service.'],
                    ],
                    'required' => ['id', 'record'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'delete_birth_record',
                'description' => 'Permanently delete a local birth registration record. This is irreversible. Only call after the user explicitly confirms deletion of the exact record; confirmation must be the literal string DELETE. Superadmin-only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'minimum' => 1],
                        'confirmation' => ['type' => 'string', 'enum' => ['DELETE']],
                    ],
                    'required' => ['id', 'confirmation'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_certificate_types',
                'description' => 'List all available Union Parishad certificate types (e.g., nagorik, trade, warish, character) and their Bangla/English names.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_id' => [
                            'type' => 'integer',
                            'description' => 'Optional Union ID to filter application counts.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'submit_certificate_application',
                'description' => 'Submit a new Union Parishad certificate application. IMPORTANT: Before calling this tool, always summarize all collected applicant details and ask the user to confirm.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'certificate_type' => ['type' => 'string', 'description' => 'Certificate slug, e.g. "nagorik", "trade", "warish", "character".'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code where the application is being submitted.'],
                        'name_bn' => ['type' => 'string', 'description' => 'Applicant full name in Bangla.'],
                        'name_en' => ['type' => 'string', 'description' => 'Applicant full name in English.'],
                        'father_name_bn' => ['type' => 'string', 'description' => 'Father name in Bangla.'],
                        'father_name_en' => ['type' => 'string', 'description' => 'Father name in English.'],
                        'mother_name_bn' => ['type' => 'string', 'description' => 'Mother name in Bangla.'],
                        'mother_name_en' => ['type' => 'string', 'description' => 'Mother name in English.'],
                        'nid' => ['type' => 'string', 'description' => 'National ID number (10, 13, or 17 digits).'],
                        'birth_id' => ['type' => 'string', 'description' => 'Birth Registration number (17 digits).'],
                        'passport_no' => ['type' => 'string', 'description' => 'Passport number if applicable.'],
                        'birth_date' => ['type' => 'string', 'description' => 'Date of birth (YYYY-MM-DD).'],
                        'gender' => ['type' => 'string', 'description' => 'Gender (male, female, other).'],
                        'applicant_phone' => ['type' => 'string', 'description' => 'Applicant mobile number.'],
                        'religion' => ['type' => 'string', 'description' => 'Religion.'],
                        'marital_status' => ['type' => 'string', 'description' => 'Marital status.'],
                        'occupation' => ['type' => 'string', 'description' => 'Occupation.'],
                        'present_ward_no' => ['type' => 'string', 'description' => 'Present address ward number.'],
                        'present_village_bn' => ['type' => 'string', 'description' => 'Present village/area in Bangla.'],
                        'present_village_en' => ['type' => 'string', 'description' => 'Present village/area in English.'],
                        'present_postoffice_bn' => ['type' => 'string', 'description' => 'Present post office in Bangla.'],
                        'present_upazila_bn' => ['type' => 'string', 'description' => 'Present upazila in Bangla.'],
                        'present_district_bn' => ['type' => 'string', 'description' => 'Present district in Bangla.'],
                        'permanent_ward_no' => ['type' => 'string', 'description' => 'Permanent address ward number.'],
                        'permanent_village_bn' => ['type' => 'string', 'description' => 'Permanent village/area in Bangla.'],
                        'permanent_village_en' => ['type' => 'string', 'description' => 'Permanent village/area in English.'],
                        'permanent_postoffice_bn' => ['type' => 'string', 'description' => 'Permanent post office in Bangla.'],
                        'permanent_upazila_bn' => ['type' => 'string', 'description' => 'Permanent upazila in Bangla.'],
                        'permanent_district_bn' => ['type' => 'string', 'description' => 'Permanent district in Bangla.'],
                        'extra_data' => ['type' => 'object', 'description' => 'Any certificate-specific extra fields as key-value pairs.'],
                    ],
                    'required' => ['certificate_type', 'union_code'],
                ],
            ],
            [
                'name' => 'check_application_status',
                'description' => 'Check the current status of a certificate application by application_id (tracking number), sonod_number, or applicant identifier (NID/phone/name).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'application_id' => ['type' => 'string', 'description' => 'Application tracking ID.'],
                        'sonod_number' => ['type' => 'string', 'description' => 'Issued certificate (Sonod) number.'],
                        'identifier' => ['type' => 'string', 'description' => 'Fallback search term such as NID, phone, or applicant name.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug.'],
                        'union_id' => ['type' => 'integer', 'description' => 'Optional Union ID.'],
                    ],
                ],
            ],
            [
                'name' => 'get_application_pdf_link',
                'description' => 'Get a PDF/download link for an issued certificate application (alias/friendly name for get_certificate_download_link).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'application_id' => ['type' => 'string', 'description' => 'Application tracking ID.'],
                        'sonod_number' => ['type' => 'string', 'description' => 'Issued certificate (Sonod) number.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug.'],
                        'lang' => ['type' => 'string', 'enum' => ['bangla', 'english'], 'description' => 'Certificate language (default: bangla).'],
                    ],
                ],
            ],
            [
                'name' => 'get_certificate_download_link',
                'description' => 'Generate a time-limited, signed PDF download URL for an approved certificate. Present the returned download_url as a clickable link to the user.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'application_id' => ['type' => 'string', 'description' => 'Application tracking ID.'],
                        'sonod_number' => ['type' => 'string', 'description' => 'Issued certificate (Sonod) number.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug.'],
                        'lang' => [
                            'type' => 'string',
                            'enum' => ['bangla', 'english'],
                            'default' => 'bangla',
                            'description' => 'Certificate language: "bangla" or "english".',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'list_unions',
                'description' => 'List or search Union Parishads. Use this to find union_id/union_code before submitting an application. Supports search by name/code and filters by district/upazila/status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Search term (union name, union code, upazila, district, etc.).'],
                        'district' => ['type' => 'string', 'description' => 'Filter by district name (English).'],
                        'upazila' => ['type' => 'string', 'description' => 'Filter by upazila name (English).'],
                        'union_code' => ['type' => 'string', 'description' => 'Exact/partial union code to match.'],
                        'status' => ['type' => 'string', 'enum' => ['0', '1'], 'description' => 'Filter by active status: 1=active, 0=inactive.'],
                        'page' => ['type' => 'integer', 'description' => 'Page number (default 1).'],
                        'limit' => ['type' => 'integer', 'description' => 'Results per page (default 10, max 50).'],
                    ],
                ],
            ],
            [
                'name' => 'resolve_union_from_address',
                'description' => 'Resolve/suggest Union Parishads (union_code/union_id) from address parts (district, upazila, union name, post office, village/ward). Use before submitting an application when union_code is unknown. When multiple matches are returned, show them to the user as selectable options and ask the user to confirm the correct union before submission.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'district' => ['type' => 'string', 'description' => 'District name (Bangla or English).'],
                        'upazila' => ['type' => 'string', 'description' => 'Upazila name (Bangla or English).'],
                        'union_name' => ['type' => 'string', 'description' => 'Union name (Bangla or English).'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code if known.'],
                        'post_office' => ['type' => 'string', 'description' => 'Post office name (Bangla or English).'],
                        'village' => ['type' => 'string', 'description' => 'Village/area name (optional hint).'],
                        'ward_no' => ['type' => 'string', 'description' => 'Ward number (optional hint).'],
                        'limit' => ['type' => 'integer', 'description' => 'Max matches to return (default 10).'],
                    ],
                ],
            ],
            [
                'name' => 'submit_warish_application',
                'description' => 'Submit a Warish (succession/inheritance) certificate application with heir/member list. IMPORTANT: Before calling this tool, summarize applicant details and all members, then ask the user to confirm.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_code' => ['type' => 'string', 'description' => 'Union code where the application is being submitted.'],
                        'name_bn' => ['type' => 'string', 'description' => 'Deceased/applicant full name in Bangla.'],
                        'name_en' => ['type' => 'string', 'description' => 'Deceased/applicant full name in English.'],
                        'father_name_bn' => ['type' => 'string', 'description' => 'Father name in Bangla.'],
                        'father_name_en' => ['type' => 'string', 'description' => 'Father name in English.'],
                        'mother_name_bn' => ['type' => 'string', 'description' => 'Mother name in Bangla.'],
                        'mother_name_en' => ['type' => 'string', 'description' => 'Mother name in English.'],
                        'nid' => ['type' => 'string', 'description' => 'National ID number (10, 13, or 17 digits).'],
                        'birth_id' => ['type' => 'string', 'description' => 'Birth Registration number (17 digits).'],
                        'birth_date' => ['type' => 'string', 'description' => 'Date of birth (YYYY-MM-DD).'],
                        'gender' => ['type' => 'string', 'description' => 'Gender (male, female, other).'],
                        'applicant_phone' => ['type' => 'string', 'description' => 'Applicant mobile number.'],
                        'religion' => ['type' => 'string', 'description' => 'Religion.'],
                        'marital_status' => ['type' => 'string', 'description' => 'Marital status.'],
                        'present_ward_no' => ['type' => 'string', 'description' => 'Present address ward number.'],
                        'present_village_bn' => ['type' => 'string', 'description' => 'Present village/area in Bangla.'],
                        'present_village_en' => ['type' => 'string', 'description' => 'Present village/area in English.'],
                        'present_postoffice_bn' => ['type' => 'string', 'description' => 'Present post office in Bangla.'],
                        'present_upazila_bn' => ['type' => 'string', 'description' => 'Present upazila in Bangla.'],
                        'present_district_bn' => ['type' => 'string', 'description' => 'Present district in Bangla.'],
                        'permanent_ward_no' => ['type' => 'string', 'description' => 'Permanent address ward number.'],
                        'permanent_village_bn' => ['type' => 'string', 'description' => 'Permanent village/area in Bangla.'],
                        'permanent_village_en' => ['type' => 'string', 'description' => 'Permanent village/area in English.'],
                        'permanent_postoffice_bn' => ['type' => 'string', 'description' => 'Permanent post office in Bangla.'],
                        'permanent_upazila_bn' => ['type' => 'string', 'description' => 'Permanent upazila in Bangla.'],
                        'permanent_district_bn' => ['type' => 'string', 'description' => 'Permanent district in Bangla.'],
                        'members' => [
                            'type' => 'array',
                            'description' => 'List of heirs/warish members.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'serial_no' => ['type' => 'integer', 'description' => 'Serial number.'],
                                    'name_bn' => ['type' => 'string', 'description' => 'Heir name in Bangla.'],
                                    'name_en' => ['type' => 'string', 'description' => 'Heir name in English.'],
                                    'relation' => ['type' => 'string', 'description' => 'Relation to deceased.'],
                                    'birth_date' => ['type' => 'string', 'description' => 'Birth date (YYYY-MM-DD) or age text.'],
                                    'nid' => ['type' => 'string', 'description' => 'Heir NID/birth registration number.'],
                                    'marital_status' => ['type' => 'string', 'description' => 'Marital status.'],
                                    'is_alive' => ['type' => 'boolean', 'description' => 'Whether heir is alive (true=alive, false=dead).'],
                                    'percentage' => ['type' => 'number', 'description' => 'Inheritance percentage/share if applicable.'],
                                ],
                                'required' => ['name_bn', 'relation'],
                            ],
                        ],
                        'extra_data' => ['type' => 'object', 'description' => 'Any extra certificate-specific fields.'],
                    ],
                    'required' => ['union_code', 'members'],
                ],
            ],
            [
                'name' => 'submit_warish_applications_bulk',
                'description' => 'Bulk submit multiple Warish (succession) certificate applications in one call (গণ এন্ট্রি). IMPORTANT: Before calling, summarize all applications and members and ask the user to confirm. Max 25 applications per call.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'applications' => [
                            'type' => 'array',
                            'description' => 'List of warish applications to submit.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'union_code' => ['type' => 'string'],
                                    'name_bn' => ['type' => 'string'],
                                    'name_en' => ['type' => 'string'],
                                    'father_name_bn' => ['type' => 'string'],
                                    'mother_name_bn' => ['type' => 'string'],
                                    'nid' => ['type' => 'string'],
                                    'birth_id' => ['type' => 'string'],
                                    'birth_date' => ['type' => 'string'],
                                    'gender' => ['type' => 'string'],
                                    'religion' => ['type' => 'string'],
                                    'marital_status' => ['type' => 'string'],
                                    'resident' => ['type' => 'string'],
                                    'applicant_name' => ['type' => 'string'],
                                    'applicant_phone' => ['type' => 'string'],
                                    'present_village_bn' => ['type' => 'string'],
                                    'present_ward_no' => ['type' => 'string'],
                                    'present_postoffice_bn' => ['type' => 'string'],
                                    'present_upazila_bn' => ['type' => 'string'],
                                    'present_district_bn' => ['type' => 'string'],
                                    'permanent_village_bn' => ['type' => 'string'],
                                    'permanent_ward_no' => ['type' => 'string'],
                                    'permanent_postoffice_bn' => ['type' => 'string'],
                                    'permanent_upazila_bn' => ['type' => 'string'],
                                    'permanent_district_bn' => ['type' => 'string'],
                                    'members' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'name_bn' => ['type' => 'string'],
                                                'name_en' => ['type' => 'string'],
                                                'relation' => ['type' => 'string'],
                                                'birth_date' => ['type' => 'string'],
                                                'nid' => ['type' => 'string'],
                                                'marital_status' => ['type' => 'string'],
                                                'is_alive' => ['type' => 'boolean'],
                                                'percentage' => ['type' => 'number'],
                                                'serial_no' => ['type' => 'integer'],
                                            ],
                                            'required' => ['name_bn', 'relation'],
                                        ],
                                    ],
                                ],
                                'required' => ['union_code', 'members'],
                            ],
                        ],
                    ],
                    'required' => ['applications'],
                ],
            ],
            [
                'name' => 'submit_trade_license_application',
                'description' => 'Submit a Trade License (ট্রেড লাইসেন্স) application with business details. IMPORTANT: Before calling, summarize owner and business details and ask the user to confirm.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_code' => ['type' => 'string', 'description' => 'Union code where the application is being submitted.'],
                        'name_bn' => ['type' => 'string', 'description' => 'Owner name in Bangla.'],
                        'name_en' => ['type' => 'string', 'description' => 'Owner name in English.'],
                        'father_name_bn' => ['type' => 'string'],
                        'mother_name_bn' => ['type' => 'string'],
                        'nid' => ['type' => 'string'],
                        'birth_id' => ['type' => 'string'],
                        'birth_date' => ['type' => 'string'],
                        'gender' => ['type' => 'string'],
                        'religion' => ['type' => 'string'],
                        'marital_status' => ['type' => 'string'],
                        'resident' => ['type' => 'string'],
                        'applicant_name' => ['type' => 'string'],
                        'applicant_phone' => ['type' => 'string'],
                        'present_village_bn' => ['type' => 'string'],
                        'present_ward_no' => ['type' => 'string'],
                        'present_postoffice_bn' => ['type' => 'string'],
                        'present_upazila_bn' => ['type' => 'string'],
                        'present_district_bn' => ['type' => 'string'],
                        'permanent_village_bn' => ['type' => 'string'],
                        'permanent_ward_no' => ['type' => 'string'],
                        'permanent_postoffice_bn' => ['type' => 'string'],
                        'permanent_upazila_bn' => ['type' => 'string'],
                        'permanent_district_bn' => ['type' => 'string'],
                        'business_name_bn' => ['type' => 'string', 'description' => 'Business name in Bangla.'],
                        'business_name_en' => ['type' => 'string', 'description' => 'Business name in English.'],
                        'business_type' => ['type' => 'integer', 'description' => 'Business type ID.'],
                        'business_ownership_type' => ['type' => 'integer', 'description' => 'Ownership type ID.'],
                        'paid_up_capital' => ['type' => 'number'],
                        'vat_id' => ['type' => 'string'],
                        'tax_id' => ['type' => 'string'],
                        'business_village_bn' => ['type' => 'string'],
                        'business_ward_no' => ['type' => 'string'],
                        'business_postoffice_bn' => ['type' => 'string'],
                        'business_upazila_bn' => ['type' => 'string'],
                        'business_district_bn' => ['type' => 'string'],
                    ],
                    'required' => ['union_code', 'business_name_bn'],
                ],
            ],
            [
                'name' => 'get_application_details',
                'description' => 'Get full details of a certificate application by application_id or sonod_number (includes applicant, addresses, certificate info, and warish members when applicable).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'application_id' => ['type' => 'string', 'description' => 'Application tracking ID.'],
                        'sonod_number' => ['type' => 'string', 'description' => 'Issued certificate (Sonod) number.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug.'],
                        'union_id' => ['type' => 'integer', 'description' => 'Optional Union ID.'],
                    ],
                ],
            ],
            [
                'name' => 'list_applications_by_phone_or_nid',
                'description' => 'List applications by citizen identifier (phone/NID/birth ID/name/application ID). Alias of list_applications_by_identifier.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'identifier' => ['type' => 'string', 'description' => 'Phone number, NID, birth ID, passport, application ID, sonod number, or applicant name.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug filter.'],
                        'union_id' => ['type' => 'integer', 'description' => 'Optional Union ID filter.'],
                        'status' => ['type' => 'string', 'description' => 'Optional status filter.'],
                        'page' => ['type' => 'integer', 'description' => 'Page number (default 1).'],
                        'limit' => ['type' => 'integer', 'description' => 'Results per page (default 10, max 50).'],
                    ],
                    'required' => ['identifier'],
                ],
            ],
            [
                'name' => 'list_applications_by_identifier',
                'description' => 'Search/list certificate applications by phone/NID/name/application ID with pagination. Useful when a citizen does not know the exact tracking number.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'identifier' => ['type' => 'string', 'description' => 'Search term: phone number, NID, birth ID, passport, application ID, sonod number, or applicant name.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug filter.'],
                        'union_id' => ['type' => 'integer', 'description' => 'Optional Union ID filter.'],
                        'status' => ['type' => 'string', 'description' => 'Optional status filter (e.g., Pending, Approved, Rejected, On Hold, Active).'],
                        'page' => ['type' => 'integer', 'description' => 'Page number (default 1).'],
                        'limit' => ['type' => 'integer', 'description' => 'Results per page (default 10, max 50).'],
                    ],
                    'required' => ['identifier'],
                ],
            ],
            [
                'name' => 'list_chairman_members',
                'description' => 'List chairman/secretary/members (personnel) for a union. Alias of get_union_contacts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_id' => ['type' => 'integer', 'description' => 'Union ID.'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code (used when union_id is absent).'],
                    ],
                ],
            ],
            [
                'name' => 'get_union_contacts',
                'description' => 'Get union contact info and key personnel (chairman/secretary/members) for a union. Use union_id or union_code.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_id' => ['type' => 'integer', 'description' => 'Union ID.'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code (used when union_id is absent).'],
                    ],
                ],
            ],
            [
                'name' => 'get_union_details',
                'description' => 'Get full details of a single Union Parishad by union_id or union_code (names, administrative area, address, contacts, coordinates, active status).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_id' => ['type' => 'integer', 'description' => 'Union ID.'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code (used when union_id is absent).'],
                    ],
                ],
            ],
            [
                'name' => 'list_applications',
                'description' => 'List certificate applications with optional union/certificate-type/status filters and pagination (superadmin overview; use list_applications_by_identifier for citizen identifier search).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'union_id' => ['type' => 'integer', 'description' => 'Optional Union ID filter.'],
                        'certificate_type' => ['type' => 'string', 'description' => 'Optional certificate type slug filter.'],
                        'status' => ['type' => 'string', 'description' => 'Optional status filter (e.g., Pending, Approved, Rejected, On Hold).'],
                        'search' => ['type' => 'string', 'description' => 'Optional free-text search term.'],
                        'page' => ['type' => 'integer', 'description' => 'Page number (default 1).'],
                        'limit' => ['type' => 'integer', 'description' => 'Results per page (default 10, max 50).'],
                    ],
                ],
            ],
            [
                'name' => 'get_dashboard_stats',
                'description' => 'Aggregate application statistics: total count, counts by status, and counts by certificate type.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object)[],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'review_application',
                'description' => 'Superadmin review action on a certificate application: approve or reject with a mandatory reason (persisted to the approval audit trail). IMPORTANT: confirm the application, action, and reason with the user before calling.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'application_id' => ['type' => 'string', 'description' => 'Application tracking ID to review.'],
                        'action' => ['type' => 'string', 'enum' => ['approve', 'reject'], 'description' => 'Review action.'],
                        'reason' => ['type' => 'string', 'description' => 'Mandatory reason/note (min 3 chars), stored in the audit trail.'],
                        'approval_date' => ['type' => 'string', 'description' => 'Approval date (YYYY-MM-DD or DD-MM-YYYY); defaults to today. Approve only.'],
                        'fiscal_year' => ['type' => 'string', 'description' => 'Trade only: fiscal year (required for trade approvals).'],
                        'ownership_type_id' => ['type' => 'integer', 'description' => 'Trade only: ownership type ID (required for trade approvals).'],
                        'business_type_id' => ['type' => 'integer', 'description' => 'Trade only: business type ID (required for trade approvals).'],
                    ],
                    'required' => ['application_id', 'action', 'reason'],
                ],
            ],
            [
                'name' => 'approve_application',
                'description' => 'Approve a certificate application (superadmin-only). Alias of review_application with action=approve. IMPORTANT: confirm with user before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['application_id'=>['type'=>'string'],'reason'=>['type'=>'string'],'approval_date'=>['type'=>'string'],'fiscal_year'=>['type'=>'string'],'ownership_type_id'=>['type'=>'integer'],'business_type_id'=>['type'=>'integer']],'required'=>['application_id','reason']]
            ],
            [
                'name' => 'reject_application',
                'description' => 'Reject a certificate application (superadmin-only). Alias of review_application with action=reject. IMPORTANT: confirm with user before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['application_id'=>['type'=>'string'],'reason'=>['type'=>'string']],'required'=>['application_id','reason']]
            ],
            [
                'name' => 'submit_family_certificate_application',
                'description' => 'Submit a Family certificate application with members. IMPORTANT: summarize and confirm before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['union_code'=>['type'=>'string'],'name_bn'=>['type'=>'string'],'name_en'=>['type'=>'string'],'father_name_bn'=>['type'=>'string'],'mother_name_bn'=>['type'=>'string'],'nid'=>['type'=>'string'],'birth_id'=>['type'=>'string'],'birth_date'=>['type'=>'string'],'gender'=>['type'=>'string'],'religion'=>['type'=>'string'],'marital_status'=>['type'=>'string'],'resident'=>['type'=>'string'],'applicant_name'=>['type'=>'string'],'applicant_phone'=>['type'=>'string'],'present_village_bn'=>['type'=>'string'],'present_ward_no'=>['type'=>'string'],'present_postoffice_bn'=>['type'=>'string'],'present_upazila_bn'=>['type'=>'string'],'present_district_bn'=>['type'=>'string'],'permanent_village_bn'=>['type'=>'string'],'permanent_ward_no'=>['type'=>'string'],'permanent_postoffice_bn'=>['type'=>'string'],'permanent_upazila_bn'=>['type'=>'string'],'permanent_district_bn'=>['type'=>'string'],'members'=>['type'=>'array','items'=>['type'=>'object','properties'=>['name_bn'=>['type'=>'string'],'name_en'=>['type'=>'string'],'relation'=>['type'=>'string'],'birth_date'=>['type'=>'string'],'nid'=>['type'=>'string'],'marital_status'=>['type'=>'string'],'is_alive'=>['type'=>'boolean'],'percentage'=>['type'=>'number'],'serial_no'=>['type'=>'integer']],'required'=>['name_bn','relation']]]],'required'=>['union_code','members']]
            ],
            [
                'name' => 'submit_character_certificate_application',
                'description' => 'Submit a Character (?????????) certificate application. IMPORTANT: summarize and confirm before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['union_code'=>['type'=>'string'],'name_bn'=>['type'=>'string'],'name_en'=>['type'=>'string'],'father_name_bn'=>['type'=>'string'],'mother_name_bn'=>['type'=>'string'],'nid'=>['type'=>'string'],'birth_id'=>['type'=>'string'],'birth_date'=>['type'=>'string'],'gender'=>['type'=>'string'],'religion'=>['type'=>'string'],'marital_status'=>['type'=>'string'],'resident'=>['type'=>'string'],'occupation'=>['type'=>'string'],'applicant_name'=>['type'=>'string'],'applicant_phone'=>['type'=>'string'],'present_village_bn'=>['type'=>'string'],'present_ward_no'=>['type'=>'string'],'present_postoffice_bn'=>['type'=>'string'],'present_upazila_bn'=>['type'=>'string'],'present_district_bn'=>['type'=>'string'],'permanent_village_bn'=>['type'=>'string'],'permanent_ward_no'=>['type'=>'string'],'permanent_postoffice_bn'=>['type'=>'string'],'permanent_upazila_bn'=>['type'=>'string'],'permanent_district_bn'=>['type'=>'string']],'required'=>['union_code']]
            ],
            [
                'name' => 'validate_application_payload',
                'description' => 'Dry-run validation for a certificate application payload. Checks required fields, union_code, certificate type, enum/date/NID/basic format issues. Does NOT insert into DB.',
                'inputSchema' => ['type'=>'object','properties'=>['certificate_type'=>['type'=>'string'],'payload'=>['type'=>'object']],'required'=>['certificate_type','payload']]
            ],
            [
                'name' => 'bulk_application_status_check',
                'description' => 'Check status for multiple applications at once by application_id and/or sonod_number.',
                'inputSchema' => ['type'=>'object','properties'=>['application_ids'=>['type'=>'array','items'=>['type'=>'string']],'sonod_numbers'=>['type'=>'array','items'=>['type'=>'string']],'certificate_type'=>['type'=>'string']]]
            ],
            [
                'name' => 'update_application_draft',
                'description' => 'Update an existing pending/draft application (MCP admin path). Supports direct application fields (name_bn, name_en, father_name_*, mother_name_*, nid, birth_id, passport_no, birth_date, gender, occupation, resident, educational_qualification, religion, marital_status, spouse_name_*, applicant_name, applicant_phone, present_address_id, permanent_address_id, union_id) and address/ward fields via present_*/permanent_* prefixes (village_en/bn, rbs_en/bn, holding_no, ward_no, district_en/bn, upazila_en/bn, union_en/bn, postoffice_en/bn; post_office_* aliases accepted). Address fields merge into the linked address row (created or copied if missing/shared). Values must be scalar; address IDs must reference existing rows of matching type not shared with other applications. Unknown fields are returned in ignored_fields. IMPORTANT: summarize changes and confirm before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['application_id'=>['type'=>'string'],'certificate_type'=>['type'=>'string'],'fields'=>['type'=>'object','description'=>'Map of field_name to scalar new value. Address fields use present_/permanent_ prefixes, e.g. permanent_ward_no, permanent_union_bn, permanent_union_en, permanent_village_bn, permanent_postoffice_bn.']],'required'=>['application_id','fields']]
            ],
            [
                'name' => 'set_sonod_number',
                'description' => 'Set/update sonod_number for an application (admin maintenance). IMPORTANT: confirm before calling.',
                'inputSchema' => ['type'=>'object','properties'=>['application_id'=>['type'=>'string'],'sonod_number'=>['type'=>'string']],'required'=>['application_id','sonod_number']]
            ],
            [
                'name' => 'regenerate_certificate_pdf',
                'description' => 'Return a fresh signed download link for an issued certificate (PDF is generated on download endpoint).',
                'inputSchema' => ['type'=>'object','properties'=>['application_id'=>['type'=>'string'],'sonod_number'=>['type'=>'string'],'certificate_type'=>['type'=>'string'],'lang'=>['type'=>'string','enum'=>['bangla','english']]]]
            ],
            [
                'name' => 'bulk_warish_member_import_preview',
                'description' => 'Parse and preview warish member rows before bulk submit. Does NOT insert into DB.',
                'inputSchema' => ['type'=>'object','properties'=>['members'=>['type'=>'array','items'=>['type'=>'object']]],'required'=>['members']]
            ],
            [
                'name' => 'list_business_types',
                'description' => 'List trade/business types (IDs, names, fees) for trade license applications.',
                'inputSchema' => ['type'=>'object','properties'=>(object)[]]
            ],
            [
                'name' => 'list_ownership_types',
                'description' => 'List business ownership types for trade license applications.',
                'inputSchema' => ['type'=>'object','properties'=>(object)[]]
            ],
            [
                'name' => 'suggest_union_and_ward_from_village',
                'description' => 'Suggest the most likely Union Parishad and Ward number from a village name, using historical address records and certificate applications. Prioritizes exact village matches; falls back to district/upazila when no village match is found. Returns ranked suggestions with confidence scores and evidence counts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'village' => ['type' => 'string', 'description' => 'Village name (Bangla or English). Required.'],
                        'post_office' => ['type' => 'string', 'description' => 'Post office name (Bangla or English). Optional.'],
                        'upazila' => ['type' => 'string', 'description' => 'Upazila name (Bangla or English). Optional.'],
                        'district' => ['type' => 'string', 'description' => 'District name (Bangla or English). Optional.'],
                        'union_name' => ['type' => 'string', 'description' => 'Union name (Bangla or English) to filter results. Optional.'],
                        'union_code' => ['type' => 'string', 'description' => 'Union code to filter results. Optional.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'Maximum number of suggestions (default 10).'],
                    ],
                    'required' => ['village'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }
}

if (!function_exists('mcpJsonRpcResult')) {
    function mcpJsonRpcResult($id, $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ];
    }
}

if (!function_exists('mcpJsonRpcError')) {
    function mcpJsonRpcError($id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }
}

if (!function_exists('mcpAuditLog')) {
    function mcpAuditLog($mysqli, array $event): void
    {
        try {
            if (!($mysqli instanceof mysqli)) return;
            $sql = "INSERT INTO mcp_audit_logs (event_type, method_name, tool_name, actor_type, actor_id, client_id, ip_address, user_agent, ok, http_status, duration_ms, error_code, error_class, meta_json)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $mysqli->prepare($sql);
            if (!$stmt) return;
            $eventType = substr((string)($event['event_type'] ?? 'unknown'), 0, 50);
            $methodName = isset($event['method_name']) ? substr((string)$event['method_name'], 0, 100) : null;
            $toolName = isset($event['tool_name']) ? substr((string)$event['tool_name'], 0, 100) : null;
            $actorType = isset($event['actor_type']) ? substr((string)$event['actor_type'], 0, 30) : null;
            $actorId = isset($event['actor_id']) ? substr((string)$event['actor_id'], 0, 100) : null;
            $clientId = isset($event['client_id']) ? substr((string)$event['client_id'], 0, 64) : null;
            $ip = substr((string)($event['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 45);
            $ua = substr((string)($event['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
            $ok = !empty($event['ok']) ? 1 : 0;
            $httpStatus = isset($event['http_status']) ? (int)$event['http_status'] : null;
            $durationMs = isset($event['duration_ms']) ? (float)$event['duration_ms'] : null;
            $errorCode = isset($event['error_code']) ? substr((string)$event['error_code'], 0, 100) : null;
            $errorClass = isset($event['error_class']) ? substr((string)$event['error_class'], 0, 100) : null;
            $meta = $event['meta'] ?? null;
            if (is_array($meta)) {
                unset($meta['token'], $meta['access_token'], $meta['refresh_token'], $meta['authorization'], $meta['password'], $meta['client_secret']);
                $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE);
            } else {
                $metaJson = null;
            }
            $stmt->bind_param(
                'ssssssssiidsss',
                $eventType,
                $methodName,
                $toolName,
                $actorType,
                $actorId,
                $clientId,
                $ip,
                $ua,
                $ok,
                $httpStatus,
                $durationMs,
                $errorCode,
                $errorClass,
                $metaJson
            );
            $stmt->execute();
            $stmt->close();
        } catch (\Throwable $e) {
            error_log('MCP audit log write failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('handleMcpJsonRpcRequest')) {
    /**
     * Dispatch a decoded JSON-RPC 2.0 request for MCP.
     *
     * Returns ['httpStatus' => int, 'body' => array|null]
     */
    function handleMcpJsonRpcRequest(array $request, callable $toolExecutor): array
    {
        if (($request['jsonrpc'] ?? '') !== '2.0' || !isset($request['method']) || !is_string($request['method'])) {
            return [
                'httpStatus' => 400,
                'body' => mcpJsonRpcError($request['id'] ?? null, -32600, 'Invalid Request'),
            ];
        }

        $method = $request['method'];
        $hasId = array_key_exists('id', $request);
        $id = $request['id'] ?? null;
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];

        // Notifications (no id) -> 202 Accepted with empty body per MCP Streamable HTTP
        if (!$hasId || strpos($method, 'notifications/') === 0) {
            return [
                'httpStatus' => 202,
                'body' => null,
            ];
        }

        switch ($method) {
            case 'initialize':
                $requestedVersion = (string)($params['protocolVersion'] ?? '2025-03-26');
                $supportedVersions = ['2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25'];
                $negotiatedVersion = in_array($requestedVersion, $supportedVersions, true) ? $requestedVersion : '2025-03-26';
                return [
                    'httpStatus' => 200,
                    'body' => mcpJsonRpcResult($id, [
                        'protocolVersion' => $negotiatedVersion,
                        'capabilities' => [
                            'tools' => (object)[],
                        ],
                        'serverInfo' => [
                            'name' => 'cashless-union-php-mcp',
                            'version' => '1.0.0',
                        ],
                    ]),
                ];

            case 'ping':
                return [
                    'httpStatus' => 200,
                    'body' => mcpJsonRpcResult($id, (object)[]),
                ];

            case 'tools/list':
                return [
                    'httpStatus' => 200,
                    'body' => mcpJsonRpcResult($id, [
                        'tools' => getMcpToolDefinitions(),
                    ]),
                ];

            case 'tools/call':
                $toolName = (string)($params['name'] ?? '');
                $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

                if ($toolName === '') {
                    return [
                        'httpStatus' => 200,
                        'body' => mcpJsonRpcError($id, -32602, 'Invalid params: tool name is required.'),
                    ];
                }

                try {
                    $result = $toolExecutor($toolName, $arguments);
                    return [
                        'httpStatus' => 200,
                        'body' => mcpJsonRpcResult($id, [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                                ],
                            ],
                            'isError' => false,
                        ]),
                    ];
                } catch (\InvalidArgumentException $e) {
                    // Authored, developer-safe validation message: return as an actionable hint.
                    error_log('MCP tool invalid arguments [' . $toolName . ']: ' . $e->getMessage());
                    return [
                        'httpStatus' => 200,
                        'body' => mcpJsonRpcResult($id, [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Invalid arguments: ' . $e->getMessage(),
                                ],
                            ],
                            'isError' => true,
                            'error' => ['code' => 'invalid_arguments', 'retryable' => false],
                        ]),
                    ];
                } catch (\RuntimeException $e) {
                    // Business/application error with an authored message; safe to expose.
                    error_log('MCP tool runtime error [' . $toolName . ']: ' . $e->getMessage());
                    return [
                        'httpStatus' => 200,
                        'body' => mcpJsonRpcResult($id, [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Tool execution failed: ' . $e->getMessage(),
                                ],
                            ],
                            'isError' => true,
                            'error' => ['code' => 'tool_execution_failed', 'retryable' => false],
                        ]),
                    ];
                } catch (\Throwable $e) {
                    // Log full error internally. MCP is admin-authenticated; include message for debugging.
                    error_log('MCP tool call error [' . $toolName . ']: ' . $e->getMessage());
                    return [
                        'httpStatus' => 200,
                        'body' => mcpJsonRpcResult($id, [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Tool execution failed: ' . $e->getMessage(),
                                ],
                            ],
                            'isError' => true,
                            'error' => ['code' => 'tool_execution_failed', 'retryable' => false],
                        ]),
                    ];
                }

            default:
                return [
                    'httpStatus' => 200,
                    'body' => mcpJsonRpcError($id, -32601, "Method not found: {$method}"),
                ];
        }
    }
}
