# AkashPortfolio replacement

The ASP.NET Core source was reviewed read-only. It uses .NET 10, EF Core with PostgreSQL, 37 model tables, HS256 JWTs, BCrypt.Net passwords, disk-backed uploads, fixed-window throttling, CORS and a process-local WebSocket hub. Source integrations include Razorpay, SMTP, dictionary lookup, PDF extraction and Windows desktop operations. The endpoint inventory and PHP implementation status are in [API compatibility](api-compatibility.md).

The destination previously contained an e-commerce storefront and opaque bearer authentication. The revised migration replaces that code and targets a new database. A complete destination backup was made at `D:\PHP-Workspace\ecommerce-api-backup-20261130-224352-874`. Selected file hashes, including the previous environment file and Git HEAD, were compared after backup. The old MySQL database is outside the migration.

The additive MySQL baseline creates 37 portfolio tables and a rate-limit table. The namespaced table names are retained since they let a hosted database operator identify the schema and distinguish the data if the host assigns a shared database name.
