# CashLessUnionSoft — MCP Server সেটআপ ও ডিপ্লয় গাইড

এই গাইডে **Shared Hosting (Pure PHP `/mcp`)** এবং **ChatGPT / Gemini** চ্যাট এজেন্টের সাথে কানেক্ট করে নতুন সনদের আবেদন, স্ট্যাটাস চেক এবং সনদ ডাউনলোড করার সম্পূর্ণ ধাপ দেওয়া হয়েছে।

---

## ১. Shared Hosting-এ ডিপ্লয় (Pure PHP `/mcp` — কোনো Node.js লাগবে না)

এই পদ্ধতিতে আপনার বর্তমান PHP অ্যাপের ভেতর থেকেই `https://yourdomain.com/mcp` এন্ডপয়েন্ট কাজ করবে।

### ধাপ ১: কোড আপলোড / গিট পুল
`feat/mcp-api` ব্রাঞ্চের কোড আপনার Shared Hosting-এর প্রজেক্ট ফোল্ডারে আপলোড বা `git pull` করুন। নিশ্চিত করুন নিচের ফাইলগুলো রয়েছে:
* `app/Helpers/mcp_auth.php`
* `app/Helpers/mcp_rpc.php`
* `app/Http/Controllers/McpApiController.php`
* `config/csrf.php`

### ধাপ ২: `.env` কনফিগারেশন
হোস্টিংয়ের মূল `.env` ফাইলে নিচের ভেরিয়েবলগুলো যুক্ত করুন:

```env
APP_URL=https://yourdomain.com

# ৬৪ অক্ষরের শক্তিশালী র‍্যান্ডম টোকেন (নিচের কমান্ড দিয়ে তৈরি করতে পারেন)
MCP_API_TOKEN=আপনার_৬৪_অক্ষরের_গোপন_টোকেন
MCP_SIGNING_SECRET=আরেকটি_৬৪_অক্ষরের_গোপন_টোকেন
MCP_DOWNLOAD_TTL=900
```

**র‍্যান্ডম টোকেন তৈরি করার কমান্ড (টার্মিনালে):**
```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

### ধাপ ৩: Apache / Shared Hosting-এ `Authorization` হেডার নিশ্চিত করা
অনেক Shared Hosting (Apache/cPanel)-এ ডিফল্টভাবে `Authorization: Bearer ...` হেডার PHP-তে পৌঁছায় না। যদি `401 Unauthorized` আসে, তবে `public/.htaccess`-এ নিচের লাইনটি যোগ করুন:

```apache
RewriteEngine On
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

---

## ২. সার্ভার ঠিকমতো কাজ করছে কি না যাচাই (cURL টেস্ট)

টার্মিনাল থেকে নিচের কমান্ডগুলো চালিয়ে যাচাই করুন:

**১) Initialize টেস্ট:**
```bash
curl -X POST https://yourdomain.com/mcp \
  -H "Authorization: Bearer আপনার_MCP_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26"}}'
```

**২) টুল তালিকা দেখা (`tools/list`):**
```bash
curl -X POST https://yourdomain.com/mcp \
  -H "Authorization: Bearer আপনার_MCP_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
```

**৩) সনদের ধরন আনা (`get_certificate_types`):**
```bash
curl -X POST https://yourdomain.com/mcp \
  -H "Authorization: Bearer আপনার_MCP_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"get_certificate_types","arguments":{}}}'
```

---

## ৩. ChatGPT-তে কানেক্ট করার নিয়ম

1. ChatGPT-তে **Settings → Apps & Connectors → Developer Mode** (অথবা Custom MCP Connector) চালু করুন।
2. নতুন Connector যোগ করুন:
   * **Name:** `CashLessUnionSoft`
   * **MCP Server URL:** `https://yourdomain.com/mcp`
   * **Authentication:** Bearer Token / Custom Header
     * Header: `Authorization: Bearer আপনার_MCP_API_TOKEN`
3. সেভ করে নতুন চ্যাটে Connector-টি সক্রিয় করুন।

---

## ৪. Gemini-তে কানেক্ট করার নিয়ম

### ক) রিমোট HTTP (Gemini CLI / Antigravity / কাস্টম এজেন্ট)
আপনার MCP কনফিগারেশন ফাইলে (যেমন `~/.gemini/settings.json` বা Antigravity MCP config) যোগ করুন:

```json
{
  "mcpServers": {
    "cashless-union": {
      "httpUrl": "https://yourdomain.com/mcp",
      "headers": {
        "Authorization": "Bearer আপনার_MCP_API_TOKEN"
      }
    }
  }
}
```

### খ) লোকাল পিসিতে `stdio` মোডে চালাতে চাইলে (`mcp-server/`)
1. `mcp-server/` ফোল্ডারে `npm install && npm run build` চালান।
2. `mcp-server/.env` ফাইলে `UNION_API_BASE_URL` ও `MCP_API_TOKEN` সেট করুন।
3. কনফিগারেশনে যোগ করুন:

```json
{
  "mcpServers": {
    "cashless-union-local": {
      "command": "node",
      "args": ["g:/Web/CashLessUnionSoft/mcp-server/dist/index.js", "--stdio"],
      "env": {
        "UNION_API_BASE_URL": "http://127.0.0.1:8088",
        "MCP_API_TOKEN": "আপনার_MCP_API_TOKEN"
      }
    }
  }
}
```

---

## ৫. উপলব্ধ ৪টি MCP Tool ও ব্যবহারের উদাহরণ

| টুলের নাম | কাজ | উদাহরণ চ্যাট প্রম্পট |
|---|---|---|
| `get_certificate_types` | ইউনিয়নের সব সনদের ধরন দেখায় | *"কী কী সনদের জন্য আবেদন করা যাবে?"* |
| `submit_certificate_application` | নতুন আবেদন জমা দেয় | *"১ নং ইউনিয়নে করিমের নামে একটি নাগরিক সনদের আবেদন করো..."* |
| `check_application_status` | আবেদন বা সনদ নম্বরের অবস্থা দেখায় | *"TRK-1001 আবেদনের বর্তমান অবস্থা কী?"* |
| `get_certificate_download_link` | অনুমোদিত সনদের Signed PDF লিংক দেয় | *"SN-55 সনদটির বাংলা PDF ডাউনলোড লিংক দাও"* |

> **নিরাপত্তা নোট:**
> * `MCP_API_TOKEN` কখনোই ক্লায়েন্ট-সাইড JavaScript বা পাবলিক রিপোজিটরিতে রাখবেন না।
> * সনদ ডাউনলোড লিংকগুলো `MCP_DOWNLOAD_TTL` (ডিফল্ট ১৫ মিনিট) পর স্বয়ংক্রিয়ভাবে মেয়াদোত্তীর্ণ হয়ে যায়।
