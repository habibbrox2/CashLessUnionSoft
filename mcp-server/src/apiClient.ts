export interface ApiResponse<T = unknown> {
  status: 'success' | 'error' | 'warning';
  message: string;
  data?: T;
}

export class UnionApiClient {
  private readonly baseUrl: string;
  private readonly apiToken: string;

  constructor(baseUrl: string, apiToken: string) {
    this.baseUrl = baseUrl.replace(/\/+$/, '');
    this.apiToken = apiToken;
  }

  async request<T = unknown>(
    path: string,
    options: {
      method?: 'GET' | 'POST';
      query?: Record<string, string | number | undefined>;
      body?: Record<string, unknown>;
    } = {}
  ): Promise<ApiResponse<T>> {
    if (!this.apiToken) {
      throw new Error('MCP_API_TOKEN is not configured in the MCP server environment.');
    }

    const url = new URL(`${this.baseUrl}${path}`);
    if (options.query) {
      for (const [key, value] of Object.entries(options.query)) {
        if (value !== undefined && value !== '') {
          url.searchParams.set(key, String(value));
        }
      }
    }

    const headers: Record<string, string> = {
      Authorization: `Bearer ${this.apiToken}`,
      Accept: 'application/json',
    };

    const fetchOptions: RequestInit = {
      method: options.method ?? 'GET',
      headers,
    };

    if (options.body) {
      headers['Content-Type'] = 'application/json';
      fetchOptions.body = JSON.stringify(options.body);
    }

    const response = await fetch(url.toString(), fetchOptions);
    const text = await response.text();

    let parsed: ApiResponse<T>;
    try {
      parsed = JSON.parse(text) as ApiResponse<T>;
    } catch {
      throw new Error(`Unexpected non-JSON response (${response.status}): ${text.slice(0, 300)}`);
    }

    if (!response.ok || parsed.status === 'error') {
      const details = parsed.data ? ` | Details: ${JSON.stringify(parsed.data)}` : '';
      throw new Error(`${parsed.message || `HTTP ${response.status}`}${details}`);
    }

    return parsed;
  }
}
