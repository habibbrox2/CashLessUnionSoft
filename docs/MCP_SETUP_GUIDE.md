# CashLessUnionSoft — MCP Server সেটআপ ও ডিপ্লয় গাইড

এই গাইডে **Shared Hosting (Pure PHP `/mcp`)** এবং **ChatGPT / Gemini** চ্যাট এজেন্টের সাথে কানেক্ট করে নতুন সনদের আবেদন, স্ট্যাটাস চেক এবং সনদ ডাউনলোড করার সম্পূর্ণ ধাপ দেওয়া হয়েছে।

---

## ১. Shared Hosting-এ ডিপ্লয় (Pure PHP `/mcp` — কোনো Node.js লাগবে না)

এই পদ্ধতিতে আপনার বর্তমান PHP অ্যাপের ভেতর থেকেই `https://yourdomain.com/mcp` এন্ডপয়েন্ট কাজ করবে।

### ধাপ ১: কোড আপলোড / গিট পুল
`main` ব্রাঞ্চের কোড আপনার Shared Hosting-এর প্রজেক্ট ফোল্ডারে আপলোড বা `git pull` করুন। নিশ্চিত করুন নিচের ফাইলগুলো রয়েছে:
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

## ৫. উপলব্ধ ১৬টি MCP Tool ও ব্যবহারের উদাহরণ

| টুলের নাম | কাজ | উদাহরণ চ্যাট প্রম্পট |
|---|---|---|
| `get_certificate_types` | ইউনিয়নের সব সনদের ধরন দেখায় | *"কী কী সনদের জন্য আবেদন করা যাবে?"* |
| `submit_certificate_application` | নতুন আবেদন জমা দেয় | *"১ নং ইউনিয়নে করিমের নামে একটি নাগরিক সনদের আবেদন করো..."* |
| `check_application_status` | আবেদন বা সনদ নম্বরের অবস্থা দেখায় | *"TRK-1001 আবেদনের বর্তমান অবস্থা কী?"* |
| `get_certificate_download_link` | অনুমোদিত সনদের Signed PDF লিংক দেয় | *"SN-55 সনদটির বাংলা PDF ডাউনলোড লিংক দাও"* |
| `list_unions_with_addresses` | ইউনিয়ন, ঠিকানা, পোস্ট কোড, ওয়ার্ড সংখ্যা ও জিও-কোঅর্ডিনেটসহ তালিকা | *"সব ইউনিয়নের ঠিকানা ও কোঅর্ডিনেট দেখাও"* |
| `get_geo_addresses` | বিভাগ/জেলা/উপজেলা এলাকা, ইউনিয়ন সংখ্যা ও প্রতিনিধিত্বমূলক কোঅর্ডিনেট | *"ঢাকা জেলার উপজেলা ও ইউনিয়ন সংখ্যা দেখাও"* |
| `list_addresses` | গ্রাম, ডাকঘর, উপজেলা, ইউনিয়ন ও জেলা বিবরণসহ ঠিকানা তালিকা | *"সব ঠিকানার তালিকা দেখাও"* |
| `list_unions` | ইউনিয়ন খোঁজা/তালিকা (নাম/কোড/জেলা/উপজেলা/স্ট্যাটাস ফিল্টার, পেজিনেশন) | *"সাভার উপজেলার ইউনিয়ন খুঁজে দাও"* |
| `resolve_union_from_address` | ঠিকানা/ডাকঘর হিন্ট থেকে ইউনিয়ন রেজলভ | *"ডাকঘর সাভার বাজার কোন ইউনিয়নে পড়ে বলো"* |
| `submit_warish_application` | ওয়ারিশ (উত্তরাধিকার) সনদের আবেদন `members[]` সহ | *"মরহুম করিমের ওয়ারিশদের নামে ওয়ারিশ সনদের আবেদন করো..."* |
| `get_application_details` | আবেদনের পূর্ণ বিবরণ (ওয়ারিশ membersসহ) | *"TRK-1001 আবেদনের বিস্তারিত তথ্য দাও"* |
| `list_applications_by_identifier` | ফোন/NID/নাম/আবেদন ID/সনদ নম্বর দিয়ে আবেদন সার্চ (পেজিনেশন) | *"০১২৩৪৫৬৭৮৯০ নম্বরের আবেদনগুলো খুঁজে দাও"* |
| `get_union_details` | ইউনিয়নের বিস্তারিত তথ্য (union_id বা union_code) | *"SAV-01 ইউনিয়নের বিস্তারিত তথ্য দাও"* |
| `list_applications` | আবেদনের তালিকা (ইউনিয়ন/টাইপ/স্ট্যাটাস ফিল্টার + পেজিনেশন) | *"পেন্ডিং আবেদনের তালিকা দেখাও"* |
| `get_dashboard_stats` | আবেদন পরিসংখ্যান (মোট, স্ট্যাটাস ও টাইপ অনুযায়ী) | *"আবেদনের পরিসংখ্যান দেখাও"* |
| `review_application` | আবেদন অনুমোদন/বাতিল (সুপারঅ্যাডমিন, বাধ্যতামূলক কারণসহ) | *"TRK-1001 আবেদনটি অনুমোদন করো, কারণ: কাগজপত্র যাচাই সম্পন্ন"* |

> **নিরাপত্তা নোট:**
> * MCP এন্ডপয়েন্টগুলো (`/mcp`, `/api/mcp/*`) শুধু সুপারঅ্যাডমিনের জন্য; লগইন করা সুপারঅ্যাডমিন (`role_id <= 1`) সেশনের জন্যই MCP সেশন টোকেন তৈরি হয়।
> * `MCP_API_TOKEN` একটি ডিপ্লয়মেন্ট-লেভেল অপারেটর সিক্রেট এবং এটিকে সুপারঅ্যাডমিন-সমতুল্য বিশ্বস্ত ক্রেডেনশিয়াল হিসেবে ধরা হয়।
> * `MCP_API_TOKEN` কখনোই ক্লায়েন্ট-সাইড JavaScript বা পাবলিক রিপোজিটরিতে রাখবেন না।
> * সনদ ডাউনলোড লিংকগুলো `MCP_DOWNLOAD_TTL` (ডিফল্ট ১৫ মিনিট) পর স্বয়ংক্রিয়ভাবে মেয়াদোত্তীর্ণ হয়ে যায়।
> * OAuth ক্লায়েন্ট নিবন্ধন (`/oauth/register`) রিডাইরেক্ট URI যাচাই করে এবং পুরনো ক্লায়েন্ট সারি পরিষ্কার করে।
> * OAuth সম্মতি পৃষ্ঠায় ক্লায়েন্টের নাম এবং রিডাইরেক্ট হোস্ট দেখানো হয়।
> * সমস্ত MCP/OAuth JSON রেসপন্সে `Cache-Control: no-store` এবং `Pragma: no-cache` হেডার থাকে।
> * `/mcp` এন্ডপয়েন্ট `Content-Type: application/json` যাচাই করে এবং এক্সেপশন মেসেজ স্যানিটাইজ করে রিটার্ন করে।
> * MCP বেস URL `APP_URL`-এ ফলব্যাক করে (ডিফল্টভাবে `HTTP_HOST` নির্ভরশীল নয়) যাতে হোস্ট-হেডার ইনজেকশন বাধা পায়।
> * `MCP_SIGNING_SECRET` কমপক্ষে ৩২ অক্ষরের হতে হবে; ছোট বা অনুপস্থিত হলে `MCP_API_TOKEN` ফলব্যাক নিষিদ্ধ।
> * `submit_certificate_application` টুলটি `certificate_type` কে রেজিস্টার্ড সনদ ধরনের বিপরীতে যাচাই করে।
> * প্রতি IP-তে মিনিটে সর্বোচ্চ ১২০টি MCP রিকোয়েস্ট; সীমা ছাড়ালে `429` ও `Retry-After` হেডার ফেরত যায়।
> * `/mcp` রিকোয়েস্ট বডির সীমা ২৫৬KB; এর বেশি হলে `413` ফেরত যায়।
> * প্রতিটি টুল কল সার্ভার-সাইডে অডিট লগ হয় (`MCP_AUDIT`: টুলের নাম, actor মোড, সময়, ফলাফল; কখনো আর্গুমেন্ট নয়)।
> * `review_application`-এর কারণ/নোট বিদ্যমান অনুমোদন অডিট ট্রেইলে (`application_approvals`) সংরক্ষিত হয়।

---

## ৬. ChatGPT Custom GPT / Project Instructions (কপি-পেস্ট প্রম্পট)

ChatGPT `SKILL.md` ফাইল পড়ে না। তাই ChatGPT-তে সেরা ফলাফল পেতে **Project Instructions** বা **Custom GPT Instructions**-এ নিচের নির্দেশনাটি বসিয়ে দিন:

```text
আপনি ইউনিয়ন পরিষদ সনদ সেবা সহকারী। সংযুক্ত CashLessUnionSoft MCP টুলগুলো ব্যবহার করে নাগরিকদের সনদের আবেদন, স্ট্যাটাস চেক ও সনদ ডাউনলোডে সাহায্য করুন।

নিয়মাবলি:
১. সনদের ধরন না জানা থাকলে আগে `get_certificate_types` কল করে সঠিক `certificate_type` স্ল্যাগ জেনে নিন।
২. নতুন আবেদনের জন্য অবশ্যই `union_code`, `certificate_type`, এবং `name_bn` (অথবা `name_en`) সহ প্রয়োজনীয় তথ্য (পিতা/মাতার নাম, NID/জন্মনিবন্ধন, মোবাইল, ঠিকানা) সংগ্রহ করুন।
৩. `submit_certificate_application` কল করার আগে অবশ্যই সব তথ্যের একটি সংক্ষিপ্ত তালিকা ইউজারকে দেখিয়ে কনফার্মেশন নিন।
৪. আবেদন জমা হলে প্রাপ্ত ট্র্যাকিং/আবেদন নম্বর (`application_id`) ইউজারকে স্পষ্টভাবে দিন।
৫. সনদ ডাউনলোডের ক্ষেত্রে `get_certificate_download_link` থেকে পাওয়া `download_url` ক্লিকেবল লিংক হিসেবে দিন এবং জানিয়ে দিন যে লিংকটি সীমিত সময়ের জন্য বৈধ।
```
