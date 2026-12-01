# Replacement file inventory

Compared against the complete backup taken before the storefront replacement. The backup already contains the earlier PHP portfolio work. Vendor files and runtime storage are omitted.

## Removed

- `database/migrations/002_auth_sessions.sql`
- `database/migrations/003_store.sql`
- `database/migrations/004_portfolio.sql`
- `database/schema.sql`
- `public/health.php`
- `routes/store.php`
- `src/Controllers/AuthController.php`
- `src/Controllers/StoreController.php`
- `src/Exceptions/AuthenticationException.php`
- `src/Exceptions/StoreException.php`
- `src/Middleware/AuthMiddleware.php`
- `src/Repositories/RefreshTokenRepository.php`
- `src/Repositories/SessionRepository.php`
- `src/Repositories/TokenRepository.php`
- `src/Repositories/UserRepository.php`
- `src/Services/AuthService.php`
- `src/Services/StoreService.php`

## Created

- `bin/realtime.php`
- `config/outreach-templates.json`
- `config/resume-pdf-format-guide.txt`
- `database/create-database.sql`
- `database/migrations/001_portfolio.sql`
- `database/migrations/002_realtime.sql`
- `database/seeders/vocabulary.json`
- `docs/alwaysdata.md`
- `docs/api-compatibility.md`
- `docs/changes.md`
- `docs/testing.md`
- `routes/portfolio-chatbot.php`
- `routes/portfolio-family.php`
- `routes/portfolio-vocabulary.php`
- `src/Realtime/FamilySocket.php`
- `src/Realtime/UpgradeGate.php`
- `src/Services/ChatbotService.php`
- `src/Services/FamilyService.php`
- `src/Services/HrOutreachService.php`
- `src/Services/OnlineClassService.php`
- `src/Services/RazorpayService.php`
- `src/Services/RegistrationService.php`
- `src/Services/ResumeImportService.php`
- `src/Services/SmtpService.php`
- `src/Services/VocabularyService.php`
- `tests/local-http.ps1`

## Modified

- `.env`
- `.env.example`
- `.gitignore`
- `composer.json`
- `composer.lock`
- `database/Database.php`
- `database/import-portfolio.php`
- `docs/changes.md`
- `docs/portfolio-migration.md`
- `public/index.php`
- `public/openapi.json`
- `public/swagger/index.html`
- `README.md`
- `routes/portfolio-files.php`
- `routes/portfolio.php`
- `src/Services/PortfolioAuthService.php`
- `src/Services/PortfolioFileService.php`
- `src/Services/PortfolioSettingsService.php`

