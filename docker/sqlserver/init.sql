-- Run once by the db-init service. SQL Server creates no database from environment variables.
-- Safe to re-run: every statement checks before it acts.

IF DB_ID(N'marketplace') IS NULL CREATE DATABASE marketplace;
GO
IF DB_ID(N'marketplace_test') IS NULL CREATE DATABASE marketplace_test;
GO

-- Readers see the last committed version instead of waiting on writers' locks.
IF (SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = N'marketplace') = 0
    ALTER DATABASE marketplace SET READ_COMMITTED_SNAPSHOT ON WITH ROLLBACK IMMEDIATE;
GO
IF (SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = N'marketplace_test') = 0
    ALTER DATABASE marketplace_test SET READ_COMMITTED_SNAPSHOT ON WITH ROLLBACK IMMEDIATE;
GO

SELECT name, is_read_committed_snapshot_on FROM sys.databases WHERE name IN (N'marketplace', N'marketplace_test');
GO
