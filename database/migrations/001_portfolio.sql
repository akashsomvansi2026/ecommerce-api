-- AkashPortfolio EF model, MySQL baseline. Portfolio tables are isolated from storefront tables.

CREATE TABLE IF NOT EXISTS `portfolio_BlogPosts` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Title` VARCHAR(200) NOT NULL,
    `Content` LONGTEXT NOT NULL,
    `ImageUrl` LONGTEXT,
    `Category` VARCHAR(100) NOT NULL,
    `VideoId` LONGTEXT,
    `PublishedDate` DATETIME(6) NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Certifications` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Title` VARCHAR(200) NOT NULL,
    `Issuer` VARCHAR(200) NOT NULL,
    `IssueDate` DATETIME(6) NOT NULL,
    `ExpiryDate` DATETIME(6),
    `CredentialUrl` LONGTEXT,
    `ImageUrl` LONGTEXT,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotAnalyticsEvents` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `EventType` VARCHAR(50) NOT NULL,
    `EventData` TEXT,
    `SessionId` VARCHAR(100),
    `IntentName` VARCHAR(100),
    `ResponseTimeMs` DOUBLE,
    `ConfidenceScore` DOUBLE,
    `WasAnswered` BOOLEAN NOT NULL,
    `QueryText` VARCHAR(1000),
    `Category` VARCHAR(100),
    `Language` VARCHAR(10),
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    KEY `IX_ChatbotAnalyticsEvents_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotAnalyticsEvents_EventType` (`EventType`),
    KEY `IX_ChatbotAnalyticsEvents_SessionId` (`SessionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotConversations` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `SessionId` VARCHAR(100) NOT NULL,
    `VisitorIdentifier` VARCHAR(200),
    `StartedAtUtc` DATETIME(6) NOT NULL,
    `EndedAtUtc` DATETIME(6),
    `MessageCount` INT NOT NULL,
    `LastIntent` VARCHAR(100) NOT NULL,
    `IsActive` BOOLEAN NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    KEY `IX_ChatbotConversations_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotConversations_SessionId` (`SessionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotIntents` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Name` VARCHAR(100) NOT NULL,
    `NormalizedName` VARCHAR(100) NOT NULL,
    `Description` VARCHAR(500) NOT NULL,
    `Keywords` VARCHAR(1000) NOT NULL,
    `Synonyms` VARCHAR(1000) NOT NULL,
    `FallbackResponse` VARCHAR(1000) NOT NULL,
    `Priority` INT NOT NULL,
    `IsActive` BOOLEAN NOT NULL,
    `UsageCount` INT NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    KEY `IX_ChatbotIntents_IsActive` (`IsActive`),
    UNIQUE KEY `IX_ChatbotIntents_NormalizedName` (`NormalizedName`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotKnowledgeItems` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Question` VARCHAR(500) NOT NULL,
    `NormalizedQuestion` VARCHAR(500) NOT NULL,
    `Answer` TEXT NOT NULL,
    `Keywords` VARCHAR(1000) NOT NULL,
    `Category` VARCHAR(100) NOT NULL,
    `Tags` VARCHAR(500) NOT NULL,
    `Language` VARCHAR(10) NOT NULL DEFAULT 'en',
    `AlternativeQuestions` TEXT NOT NULL,
    `IsActive` BOOLEAN NOT NULL,
    `Priority` INT NOT NULL,
    `UsageCount` INT NOT NULL,
    `Version` INT NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    KEY `IX_ChatbotKnowledgeItems_Category` (`Category`),
    KEY `IX_ChatbotKnowledgeItems_IsActive` (`IsActive`),
    KEY `IX_ChatbotKnowledgeItems_Keywords` (`Keywords`(500)),
    KEY `IX_ChatbotKnowledgeItems_Language` (`Language`),
    UNIQUE KEY `IX_ChatbotKnowledgeItems_NormalizedQuestion` (`NormalizedQuestion`),
    KEY `IX_ChatbotKnowledgeItems_Priority` (`Priority`),
    KEY `IX_ChatbotKnowledgeItems_Question` (`Question`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotLeads` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Name` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `Phone` VARCHAR(50),
    `Company` VARCHAR(200),
    `Budget` VARCHAR(100),
    `Timeline` VARCHAR(100),
    `ProjectDescription` TEXT NOT NULL,
    `PreferredContactMethod` VARCHAR(50) NOT NULL,
    `SessionId` VARCHAR(100),
    `ConversationContext` TEXT,
    `Status` VARCHAR(50) NOT NULL,
    `AdminNotes` TEXT,
    `IsContacted` BOOLEAN NOT NULL,
    `ContactedAtUtc` DATETIME(6),
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    KEY `IX_ChatbotLeads_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotLeads_Email` (`Email`),
    KEY `IX_ChatbotLeads_Status` (`Status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ContactMessages` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Name` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `Subject` VARCHAR(200) NOT NULL,
    `Message` LONGTEXT NOT NULL,
    `IsRead` BOOLEAN NOT NULL,
    `ReadAtUtc` DATETIME(6),
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Educations` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Institution` VARCHAR(200) NOT NULL,
    `Degree` VARCHAR(100) NOT NULL,
    `FieldOfStudy` VARCHAR(100) NOT NULL,
    `StartDate` DATETIME(6) NOT NULL,
    `EndDate` DATETIME(6),
    `Grade` LONGTEXT,
    `Description` LONGTEXT,
    `Location` LONGTEXT,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Experiences` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Company` VARCHAR(200) NOT NULL,
    `Position` VARCHAR(100) NOT NULL,
    `Description` LONGTEXT NOT NULL,
    `StartDate` DATETIME(6) NOT NULL,
    `EndDate` DATETIME(6),
    `Location` LONGTEXT,
    `IsCurrent` BOOLEAN NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Files` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `FileName` VARCHAR(255) NOT NULL,
    `OriginalFileName` VARCHAR(255) NOT NULL,
    `Extension` VARCHAR(10) NOT NULL,
    `ContentType` VARCHAR(100) NOT NULL,
    `Module` VARCHAR(50) NOT NULL,
    `FileSize` BIGINT NOT NULL,
    `StoragePath` VARCHAR(500) NOT NULL,
    `PublicUrl` VARCHAR(500) NOT NULL,
    `CreatedOn` DATETIME(6) NOT NULL,
    `ModifiedOn` DATETIME(6),
    `DeletedOn` DATETIME(6),
    `IsDeleted` BOOLEAN NOT NULL,
    `IsActive` BOOLEAN NOT NULL,
    PRIMARY KEY (`Id`),
    KEY `IX_Files_IsDeleted` (`IsDeleted`),
    KEY `IX_Files_Module` (`Module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_HrOutreachLogs` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `CompanyName` VARCHAR(100) NOT NULL,
    `HrEmail` VARCHAR(255) NOT NULL,
    `JobTitle` VARCHAR(100) NOT NULL,
    `Subject` VARCHAR(200) NOT NULL,
    `CoverLetter` TEXT NOT NULL,
    `ResumeUrl` VARCHAR(500),
    `ResumeFileName` VARCHAR(255),
    `Status` VARCHAR(50) NOT NULL,
    `ErrorMessage` VARCHAR(1000),
    `SentAtUtc` DATETIME(6) NOT NULL,
    `AdminNotes` TEXT,
    PRIMARY KEY (`Id`),
    KEY `IX_HrOutreachLogs_CompanyName` (`CompanyName`),
    KEY `IX_HrOutreachLogs_HrEmail` (`HrEmail`),
    KEY `IX_HrOutreachLogs_SentAtUtc` (`SentAtUtc`),
    KEY `IX_HrOutreachLogs_Status` (`Status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_OnlineClasses` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Title` VARCHAR(200) NOT NULL,
    `Description` TEXT NOT NULL,
    `Subject` VARCHAR(100) NOT NULL,
    `InstructorName` VARCHAR(200) NOT NULL,
    `InstructorTitle` VARCHAR(200) NOT NULL,
    `ThumbnailUrl` VARCHAR(500) NOT NULL,
    `Theme` VARCHAR(100) NOT NULL,
    `Slug` VARCHAR(300) NOT NULL,
    `IsPublished` BOOLEAN NOT NULL,
    `SlidesJson` LONGTEXT NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    `UpdatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    KEY `IX_OnlineClasses_IsPublished` (`IsPublished`),
    KEY `IX_OnlineClasses_Slug` (`Slug`),
    KEY `IX_OnlineClasses_UpdatedAt` (`UpdatedAt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Profiles` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `FullName` VARCHAR(100) NOT NULL,
    `Title` VARCHAR(200) NOT NULL,
    `ShortBio` LONGTEXT NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `Phone` LONGTEXT,
    `Birthday` LONGTEXT,
    `Location` VARCHAR(200) NOT NULL,
    `ProfileImageUrl` LONGTEXT,
    `GitHubUrl` LONGTEXT NOT NULL,
    `LinkedInUrl` LONGTEXT NOT NULL,
    `FacebookUrl` LONGTEXT,
    `InstagramUrl` LONGTEXT,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Projects` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Title` VARCHAR(200) NOT NULL,
    `Description` LONGTEXT NOT NULL,
    `ImageUrl` LONGTEXT,
    `GitHubUrl` LONGTEXT,
    `LiveDemoUrl` LONGTEXT,
    `Status` VARCHAR(50) NOT NULL,
    `IsFeatured` BOOLEAN NOT NULL,
    `StartDate` DATETIME(6) NOT NULL,
    `EndDate` DATETIME(6),
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Registrations` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `FullName` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `Mobile` VARCHAR(15) NOT NULL,
    `Gender` VARCHAR(10) NOT NULL,
    `Address` VARCHAR(500) NOT NULL,
    `TransactionId` VARCHAR(100) NOT NULL,
    `PaymentMethod` VARCHAR(50) NOT NULL,
    `CouponCode` VARCHAR(50),
    `AmountPayable` INT NOT NULL,
    `Status` VARCHAR(50) NOT NULL,
    `AdminNotes` TEXT,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    `UpdatedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    KEY `IX_Registrations_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_Registrations_Email` (`Email`),
    KEY `IX_Registrations_Status` (`Status`),
    KEY `IX_Registrations_TransactionId` (`TransactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ServiceOfferings` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Title` VARCHAR(200) NOT NULL,
    `Description` LONGTEXT NOT NULL,
    `Icon` LONGTEXT,
    `SortOrder` INT NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_SiteSettings` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `AppearanceJson` LONGTEXT,
    `AccentColor` VARCHAR(50) NOT NULL,
    `AccentColorLight` VARCHAR(50) NOT NULL,
    `AccentColorDark` VARCHAR(50) NOT NULL,
    `BackgroundColor` VARCHAR(50) NOT NULL,
    `SurfaceColor` VARCHAR(50) NOT NULL,
    `BorderColor` VARCHAR(50) NOT NULL,
    `TextColor` VARCHAR(50) NOT NULL,
    `TextMutedColor` VARCHAR(50) NOT NULL,
    `BodyFont` VARCHAR(100) NOT NULL,
    `BaseFontSize` INT NOT NULL,
    `HeadingScale` INT NOT NULL,
    `BorderRadius` INT NOT NULL,
    `SidebarWidth` INT NOT NULL,
    `ShowParticles` BOOLEAN NOT NULL,
    `ParticlesColor` VARCHAR(50) NOT NULL,
    `CardPadding` INT NOT NULL,
    `SiteTitle` LONGTEXT NOT NULL,
    `SiteDescription` LONGTEXT NOT NULL,
    `HeroTitle` LONGTEXT NOT NULL,
    `HeroSubtitle` LONGTEXT NOT NULL,
    `ResumeTitle` LONGTEXT NOT NULL,
    `PortfolioTitle` LONGTEXT NOT NULL,
    `BlogTitle` LONGTEXT NOT NULL,
    `ContactTitle` LONGTEXT NOT NULL,
    `TestimonialsTitle` LONGTEXT NOT NULL,
    `ContactEmailLabel` LONGTEXT NOT NULL,
    `ContactPhoneLabel` LONGTEXT NOT NULL,
    `ContactBirthdayLabel` LONGTEXT NOT NULL,
    `ContactLocationLabel` LONGTEXT NOT NULL,
    `MapEmbedUrl` LONGTEXT NOT NULL,
    `ShowMap` BOOLEAN NOT NULL,
    `ContactSuccessMessage` LONGTEXT NOT NULL,
    `ContactSuccessSubtext` LONGTEXT NOT NULL,
    `DownloadCvText` LONGTEXT NOT NULL,
    `ParticleCount` INT NOT NULL,
    `ParticleSpeed` INT NOT NULL,
    `ParticleOpacity` DECIMAL(38,12) NOT NULL,
    `ParticleSize` INT NOT NULL,
    `PortfolioCategories` LONGTEXT NOT NULL,
    `ResumeUrl` LONGTEXT,
    `MobileExperienceValue` LONGTEXT NOT NULL,
    `MobileExperienceLabel` LONGTEXT NOT NULL,
    `MobileExperienceCaption` LONGTEXT NOT NULL,
    `MobileServicesValue` LONGTEXT NOT NULL,
    `MobileServicesLabel` LONGTEXT NOT NULL,
    `MobileServicesCaption` LONGTEXT NOT NULL,
    `MobileTechTitle` LONGTEXT NOT NULL,
    `MobileTechSubtitle` LONGTEXT NOT NULL,
    `MobileTechnologies` LONGTEXT NOT NULL,
    `MobileAboutGreeting` LONGTEXT NOT NULL,
    `MobileAboutHeadline` LONGTEXT NOT NULL,
    `MobileAboutHeadlineAccent` LONGTEXT NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Skills` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Name` VARCHAR(100) NOT NULL,
    `Category` VARCHAR(100) NOT NULL,
    `ProficiencyLevel` INT NOT NULL,
    `SortOrder` INT NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Testimonials` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `AuthorName` VARCHAR(100) NOT NULL,
    `AuthorRole` VARCHAR(200) NOT NULL,
    `Text` LONGTEXT NOT NULL,
    `AvatarUrl` VARCHAR(500),
    `SortOrder` INT NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Users` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `FullName` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `PasswordHash` LONGTEXT NOT NULL,
    `Role` VARCHAR(50) NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    UNIQUE KEY `IX_Users_Email` (`Email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_VocabularyWords` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `EnglishWord` VARCHAR(200) NOT NULL,
    `HindiWord` VARCHAR(200) NOT NULL,
    `PhoneticPronunciation` VARCHAR(500) NOT NULL,
    `Meaning` VARCHAR(1000) NOT NULL,
    `ExampleSentence` VARCHAR(1000) NOT NULL,
    `Category` VARCHAR(100) NOT NULL,
    `DifficultyLevel` INT NOT NULL,
    `AudioUrl` VARCHAR(500) NOT NULL,
    `SortOrder` INT NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    `UpdatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    KEY `IX_VocabularyWords_Category` (`Category`),
    KEY `IX_VocabularyWords_EnglishWord` (`EnglishWord`),
    KEY `IX_VocabularyWords_HindiWord` (`HindiWord`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotConversationMessages` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ConversationId` INT NOT NULL,
    `Role` VARCHAR(20) NOT NULL,
    `Content` TEXT NOT NULL,
    `Intent` VARCHAR(100),
    `ConfidenceScore` DOUBLE,
    `KnowledgeItemId` INT,
    `Metadata` TEXT,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ConversationId`) REFERENCES `portfolio_ChatbotConversations` (`Id`) ON DELETE CASCADE,
    FOREIGN KEY (`KnowledgeItemId`) REFERENCES `portfolio_ChatbotKnowledgeItems` (`Id`) ON DELETE SET NULL,
    KEY `IX_ChatbotConversationMessages_ConversationId` (`ConversationId`),
    KEY `IX_ChatbotConversationMessages_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotConversationMessages_KnowledgeItemId` (`KnowledgeItemId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotQueries` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `Query` VARCHAR(1000) NOT NULL,
    `MatchedAnswer` TEXT,
    `ChatbotKnowledgeItemId` INT,
    `WasAnswered` BOOLEAN NOT NULL,
    `IsReviewed` BOOLEAN NOT NULL,
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ChatbotKnowledgeItemId`) REFERENCES `portfolio_ChatbotKnowledgeItems` (`Id`) ON DELETE SET NULL,
    KEY `IX_ChatbotQueries_ChatbotKnowledgeItemId` (`ChatbotKnowledgeItemId`),
    KEY `IX_ChatbotQueries_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotQueries_IsReviewed` (`IsReviewed`),
    KEY `IX_ChatbotQueries_WasAnswered` (`WasAnswered`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ProjectTechnologies` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ProjectId` INT NOT NULL,
    `Name` VARCHAR(100) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ProjectId`) REFERENCES `portfolio_Projects` (`Id`) ON DELETE CASCADE,
    KEY `IX_ProjectTechnologies_ProjectId` (`ProjectId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Children` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ParentUserId` INT NOT NULL,
    `Name` VARCHAR(100) NOT NULL,
    `Nickname` VARCHAR(100),
    `AvatarUrl` VARCHAR(500),
    `Grade` VARCHAR(50),
    `SchoolName` VARCHAR(200),
    `IsTrackingEnabled` BOOLEAN NOT NULL,
    `DeviceId` VARCHAR(200),
    `DeviceName` VARCHAR(200),
    `Platform` VARCHAR(50),
    `AppVersion` VARCHAR(50),
    `Battery` INT,
    `IsCharging` BOOLEAN,
    `NetworkType` VARCHAR(50),
    `LastSyncAt` DATETIME(6),
    `CreatedAt` DATETIME(6) NOT NULL,
    `UpdatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ParentUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_Children_DeviceId` (`DeviceId`),
    KEY `IX_Children_ParentUserId` (`ParentUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_EmergencyContacts` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ParentUserId` INT NOT NULL,
    `Name` VARCHAR(100) NOT NULL,
    `Phone` VARCHAR(20) NOT NULL,
    `Relationship` VARCHAR(100),
    `Priority` INT NOT NULL,
    `Enabled` BOOLEAN NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ParentUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_EmergencyContacts_ParentUserId` (`ParentUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Geofences` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ParentUserId` INT NOT NULL,
    `Name` VARCHAR(200) NOT NULL,
    `Latitude` DOUBLE NOT NULL,
    `Longitude` DOUBLE NOT NULL,
    `RadiusMeters` DOUBLE NOT NULL,
    `Address` VARCHAR(500),
    `Enabled` BOOLEAN NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    `UpdatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ParentUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_Geofences_ParentUserId` (`ParentUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Guardians` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `OwnerUserId` INT NOT NULL,
    `Name` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(255) NOT NULL,
    `Phone` VARCHAR(20),
    `Status` VARCHAR(20) NOT NULL,
    `PermissionsJson` LONGTEXT NOT NULL,
    `InvitedAtUtc` DATETIME(6) NOT NULL,
    `AvatarUrl` LONGTEXT,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`OwnerUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_Guardians_Email` (`Email`),
    KEY `IX_Guardians_OwnerUserId` (`OwnerUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_Notifications` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ParentUserId` INT NOT NULL,
    `Title` VARCHAR(200) NOT NULL,
    `Body` TEXT NOT NULL,
    `Category` VARCHAR(50) NOT NULL,
    `ChildId` INT,
    `ChildName` VARCHAR(100),
    `IsRead` BOOLEAN NOT NULL,
    `PayloadJson` LONGTEXT,
    `CreatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ParentUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_Notifications_CreatedAt` (`CreatedAt`),
    KEY `IX_Notifications_IsRead` (`IsRead`),
    KEY `IX_Notifications_ParentUserId` (`ParentUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_PairingCodes` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ParentUserId` INT NOT NULL,
    `Code` VARCHAR(20) NOT NULL,
    `ExpiresAtUtc` DATETIME(6) NOT NULL,
    `IsUsed` BOOLEAN NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ParentUserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    UNIQUE KEY `IX_PairingCodes_Code` (`Code`),
    KEY `IX_PairingCodes_ExpiresAtUtc` (`ExpiresAtUtc`),
    KEY `IX_PairingCodes_IsUsed` (`IsUsed`),
    KEY `IX_PairingCodes_ParentUserId` (`ParentUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_RefreshTokens` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `UserId` INT NOT NULL,
    `Token` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `ExpiresAt` DATETIME(6) NOT NULL,
    `IsRevoked` BOOLEAN NOT NULL,
    `CreatedAt` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`UserId`) REFERENCES `portfolio_Users` (`Id`) ON DELETE CASCADE,
    KEY `IX_RefreshTokens_UserId` (`UserId`),
    UNIQUE KEY `UX_portfolio_refresh_token` (`Token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_ChatbotFeedbacks` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `QueryId` INT NOT NULL,
    `IsPositive` BOOLEAN NOT NULL,
    `Comment` VARCHAR(1000),
    `SessionId` VARCHAR(100),
    `CreatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`QueryId`) REFERENCES `portfolio_ChatbotQueries` (`Id`) ON DELETE CASCADE,
    KEY `IX_ChatbotFeedbacks_CreatedAtUtc` (`CreatedAtUtc`),
    KEY `IX_ChatbotFeedbacks_QueryId` (`QueryId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_LatestLocations` (
    `ChildId` INT NOT NULL,
    `Latitude` DOUBLE NOT NULL,
    `Longitude` DOUBLE NOT NULL,
    `AccuracyMeters` DOUBLE,
    `SpeedMps` DOUBLE,
    `Heading` DOUBLE,
    `Address` LONGTEXT,
    `UpdatedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`ChildId`),
    FOREIGN KEY (`ChildId`) REFERENCES `portfolio_Children` (`Id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_LocationPoints` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ChildId` INT NOT NULL,
    `Latitude` DOUBLE NOT NULL,
    `Longitude` DOUBLE NOT NULL,
    `AccuracyMeters` DOUBLE,
    `SpeedMps` DOUBLE,
    `Heading` DOUBLE,
    `Address` LONGTEXT,
    `RecordedAtUtc` DATETIME(6) NOT NULL,
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ChildId`) REFERENCES `portfolio_Children` (`Id`) ON DELETE CASCADE,
    KEY `IX_LocationPoints_ChildId_RecordedAtUtc` (`ChildId`, `RecordedAtUtc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_SosEvents` (
    `Id` INT NOT NULL AUTO_INCREMENT,
    `ChildId` INT NOT NULL,
    `ChildName` VARCHAR(100) NOT NULL,
    `TriggeredAtUtc` DATETIME(6) NOT NULL,
    `Latitude` DOUBLE,
    `Longitude` DOUBLE,
    `Address` VARCHAR(500),
    `Battery` INT,
    `Status` VARCHAR(20) NOT NULL,
    `AcknowledgedAtUtc` DATETIME(6),
    `ResolvedAtUtc` DATETIME(6),
    PRIMARY KEY (`Id`),
    FOREIGN KEY (`ChildId`) REFERENCES `portfolio_Children` (`Id`) ON DELETE CASCADE,
    KEY `IX_SosEvents_ChildId` (`ChildId`),
    KEY `IX_SosEvents_Status` (`Status`),
    KEY `IX_SosEvents_TriggeredAtUtc` (`TriggeredAtUtc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS `portfolio_GeofenceChildren` (
    `GeofenceId` INT NOT NULL,
    `ChildId` INT NOT NULL,
    PRIMARY KEY (`GeofenceId`, `ChildId`),
    FOREIGN KEY (`ChildId`) REFERENCES `portfolio_Children` (`Id`) ON DELETE CASCADE,
    FOREIGN KEY (`GeofenceId`) REFERENCES `portfolio_Geofences` (`Id`) ON DELETE CASCADE,
    KEY `IX_GeofenceChildren_ChildId` (`ChildId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS portfolio_rate_limits (
    Bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    WindowStart BIGINT NOT NULL,
    Hits INT UNSIGNED NOT NULL,
    PRIMARY KEY (Bucket, WindowStart),
    KEY IX_portfolio_rate_limits_window (WindowStart)
) ENGINE=InnoDB;
