# Digital Union 

> **Local Government Digital Union Management System**
>
> A comprehensive web application for managing municipal certificates and digital services in Dhaka, Bangladesh.

[![Repository](https://img.shields.io/badge/Repository-GitHub-blue)](https://github.com/habibbrox2/CashLessUnionSoft)
[![License](https://img.shields.io/badge/License-MIT-green)](#license)
[![Language](https://img.shields.io/badge/Language-PHP%208.2-purple)](https://www.php.net/)
[![Database](https://img.shields.io/badge/Database-MariaDB%2010.11-orange)](https://mariadb.org/)

## 📋 Features

### Core Functionality
- ✅ **Application Management** - Submit and track certificates (trade licenses, birth certificates, etc.)
- ✅ **User Authentication** - Secure login with roles and permissions
- ✅ **Admin Dashboard** - Monitor applications and generate reports
- ✅ **Multi-language Support** - English and Bengali interfaces
- ✅ **Document Management** - Upload and verify supporting documents

### Recent Enhancements (December 2026)
- 🔒 **Security Hardening** — Enforced authentication, RBAC, and union scoping across application, birth, user, and settings endpoints; restricted permission mutations to Superadmin; enforced 30-minute session inactivity timeout in `AuthService`; removed unsigned CSRF cookie fallback; added SSRF protection in `GeoService`, server-side MIME/image validation for uploads, TLS verification in BDRIS requests, and sanitized error responses.
- 🧩 **Unions Management Upgrade** — Added `established_year`, `address_bn`, `address_en`, `latitude`/`longitude` (with Google Maps preview), `union_logo` & `union_stamp_logo` uploads, `is_active`, and `remarks` fields; upgraded `/unions` with multi-criteria filtering (cascading division/district/upazila, status, ward count, expanded search, active filter chips, and preserved pagination).
- 🎨 **Frontend & Accessibility (a11y) Polish** — Fixed `application_lists.twig` non-superadmin filter crash, `layout.twig` wrapper closure, `public.twig` `new-voter` lookup, duplicate `sweetAlert.twig` includes, and `|raw`/DOM XSS vectors; added skip links, keyboard navigation, `alt`/`aria-label` attributes, and `rel="noopener noreferrer"`.
- 🔌 **MCP (Model Context Protocol) Integration** — Superadmin-only `/mcp` JSON-RPC endpoint, `/api/mcp/*` REST API, and OAuth 2.1 (PKCE + dynamic client registration) for ChatGPT/Gemini connectors; 16 tools including union lookup/address resolution, warish (succession) applications, application search, admin overview stats, and audited approve/reject review; audit-hardened (Cache-Control no-store, host-header defense, sanitized errors, `certificate_type` whitelist, signed short-TTL download links, per-IP rate limiting, request-body caps, server-side tool-call audit log). See [MCP Setup Guide (বাংলা)](docs/MCP_SETUP_GUIDE.md) and [OAuth security notes](docs/security/php-mcp-oauth.md).

## 🔧 Technology Stack

| Component | Version | Details |
|-----------|---------|----------|
| **PHP** | 8.2.12+ | Server-side logic |
| **Database** | MariaDB 10.4.32 | Data persistence |
| **Templating** | Twig 3.x | Template engine |
| **Framework** | Custom MVC | Lightweight architecture |
| **Frontend** | Bootstrap 5.x | Responsive UI |
| **Authentication** | Role-Based Access Control | Admin/User/Super Admin levels |

## 📋 Requirements

### Minimum Requirements
- **PHP** 8.0 or higher (tested on 8.2.12)
- **MariaDB** 10.4+ or **MySQL** 5.7+
- **Composer** for dependency management
- **Web Server**: Apache 2.4+ or Nginx 1.18+
- **PHP Extensions**: mysqli, gd, json, xml, mbstring

### System Requirements
- 512MB RAM (minimum)
- 100MB disk space
- OpenSSL support

## ⚡ Quick Start

### 1. Clone Repository
```bash
git clone https://github.com/habibbrox2/CashLessUnionSoft.git
cd CashLessUnionSoft
git checkout main
```

### 2. Install Dependencies
```bash
composer install
```

### 3. Environment Setup
```bash
cp .env.example .env
# Edit .env with your database credentials and APP_URL
```

### 4. Database Configuration
```bash
# Create database and import schema
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS cashless_lgdhaka CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p cashless_lgdhaka < database/tdhuedhn_lgdhaka.sql

# Apply incremental union fields upgrade
mysql -u root -p cashless_lgdhaka < database/migrations/2026_12_05_upgrade_unions_fields.sql
```

### 5. Run Locally (Development Server)
```bash
php -S 127.0.0.1:8000 -t public
```

### 5. Configure Web Server

**Apache (.htaccess included):**
```apache
<VirtualHost *:80>
    ServerName yourdomain.com
    DocumentRoot /path/to/public
    <Directory /path/to/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

**Nginx:**
```nginx
server {
    listen 80;
    server_name yourdomain.com;
    root /path/to/public;
    
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
}
```

### 6. Set Permissions
```bash
chmod -R 755 public/
chmod -R 775 storage/
chmod 644 public/index.php
```

## 📚 Documentation

- **[QUICK_START.md](QUICK_START.md)** - Detailed setup instructions
- **[AUDIT_AND_REPAIR_REPORT.md](AUDIT_AND_REPAIR_REPORT.md)** - Database audit findings
- **[TRADE_LICENSE_EXPIRY_FEATURE.md](TRADE_LICENSE_EXPIRY_FEATURE.md)** - Trade license validation
- **[docs/MCP_SETUP_GUIDE.md](docs/MCP_SETUP_GUIDE.md)** - MCP server setup and ChatGPT/Gemini connection (বাংলা)
- **[docs/security/php-mcp-oauth.md](docs/security/php-mcp-oauth.md)** - MCP OAuth 2.1 security properties and rollout
- **[docs/decisions/](docs/decisions/)** - Architecture decision records (e.g. superadmin-only MCP access)
- **[mcp-server/README.md](mcp-server/README.md)** - Node.js Remote MCP server (Streamable HTTP + stdio)

## 🗄️ Database Structure

### Core Tables
- `users` - User accounts (29 users in demo)
- `applications` - Certificate applications (225+ records)
- `business_meta` - Trade license details
- `address` - Address information
- `application_approvals` - Approval workflow
- `roles` - User role definitions
- `permissions` - Permission mappings

### Database Statistics (Current)
- **Total Tables**: 40
- **Database Dump Size**: ~3.7 MB (`database/tdhuedhn_lgdhaka.sql`)

## 🚀 Deployment

### Production Checklist
- [ ] Set `APP_ENV=production` in `.env`
- [ ] Set `APP_DEBUG=false` in `.env`
- [ ] Enable HTTPS/SSL
- [ ] Configure backups (daily)
- [ ] Set up error logging
- [ ] Configure email service
- [ ] Review security headers
- [ ] Test database migrations

### Backup Strategy
```bash
# Automated daily backup
mysqldump -u root -p tdhuedhn_lgdhaka > backups/db_$(date +%Y%m%d_%H%M%S).sql

# Or use the built-in migration system
php migrate.php
```

## 🔐 Security Features

- ✅ CSRF token protection
- ✅ SQL injection prevention (prepared statements)
- ✅ Password hashing (bcrypt)
- ✅ Role-based access control
- ✅ Input validation and sanitization
- ✅ XSS protection
- ✅ Foreign key constraints

## 🛠️ Development

### File Structure
```
├── app/
│   ├── Core/             # Router and core classes
│   ├── Http/Controllers/ # Route definitions & request handlers
│   ├── Models/           # Data models and ORM logic
│   ├── Services/         # Feature services (application, dashboard, …)
│   └── Helpers/          # Utility functions
├── bootstrap/
│   ├── autoload.php      # Composer + app autoloader, config loading
│   └── app.php           # Router, route registration, dispatch
├── config/           # Configuration files
├── database/         # Migrations and seeds
├── public/           # Web root (index.php)
│   └── assets/       # CSS, JS, images
├── resources/views/  # Twig templates
├── routes/web.php    # Route definitions
├── scripts/          # CLI and maintenance scripts
├── storage/          # Cache, logs, uploads
└── vendor/           # Composer packages
```

### Running Tests
```bash
# PHPUnit unit & integration tests
php vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit tests/Integration

# Check error logs
tail -f storage/logs/error.log
```

## 📊 Features Per Application Type

| Type | Fields | Documents | Workflow |
|------|--------|-----------|----------|
| Trade License | 15+ | 3-5 | Submission → Verification → Approval |
| Birth Certificate | 10+ | 2-3 | Submission → Verification → Issuance |
| Character Certificate | 8+ | 2-3 | Submission → Review → Approval |
| Citizenship | 12+ | 4-5 | Submission → Investigation → Approval |

## 🤝 Contributing

Contributions are welcome! Please follow these steps:

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/improvement`)
3. Commit changes (`git commit -am 'Add feature'`)
4. Push to branch (`git push origin feature/improvement`)
5. Create a Pull Request

## 📝 Changelog

### Version 1.2.1 (December 17, 2026)
- 🔒 MCP superadmin-only access: all `/mcp` and `/api/mcp/*` routes enforce `requireMcpAuth(..., true)`; session MCP tokens only for logged-in superadmins (PR #29)
- 🔐 MCP OAuth audit hardening (DCR redirect validation, consent client info, Cache-Control, host-header defense, sanitized errors, signing-secret minimum, Content-Type validation) (PR #29)
- 🧩 Five new MCP tools: `list_unions`, `resolve_union_from_address`, `submit_warish_application`, `get_application_details`, `list_applications_by_identifier` (PR #30)
-  CI runs PHPUnit unit tests on every push/PR (PR #29)

### Version 1.2.0 (December 2026)
- 🔒 Security audit remediations (auth/RBAC/union scoping, CSRF, upload validation, SSRF, TLS, session timeout, error sanitization)
- 🧩 Unions module upgrade (additional fields, logo/stamp uploads, cascading multi-filter `/unions` page, and `2026_12_05_upgrade_unions_fields.sql`)
- 🎨 Frontend bug fixes, XSS hardening, and WCAG accessibility improvements

### Version 1.1.0 (July 2026)
- ✅ Certificate template refactor with Bangla/English group layouts
- ✅ New service layer (`ApplicationService`, `DashboardService`)
- ✅ PDF generation improvements
- ✅ Controller cleanup (`GeoController`, `ApplicationControllerV2`)
- ✅ Asset updates (`bg.svg`, `bg_hd.png`) and tightened error handling

### Version 1.0.0 (April 2026)
- ✅ Initial release with core features
- ✅ Trade license expiry watermarking
- ✅ Auto-populate form fields
- ✅ Database integrity constraints
- ✅ Safety migration system

## 📧 Support

For issues and questions:
- Email: hrhabib.hrs@gmail.com
- GitHub Issues: [Create Issue](https://github.com/habibbrox2/CashLessUnionSoft/issues)

## 📄 License

This project is licensed under the MIT License. See LICENSE file for details.

## 🙏 Acknowledgments

- MariaDB for reliable database
- Twig for template engine
- Bootstrap for responsive framework
- Community contributors

---

**Last Updated**: December 17, 2026  
**Maintained By**: Hr Habib Brox  
**Repository**: https://github.com/habibbrox2/CashLessUnionSoft

## Contributing

Please read the audit reports and feature docs for more details.