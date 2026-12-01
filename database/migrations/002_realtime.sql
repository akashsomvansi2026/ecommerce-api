CREATE TABLE IF NOT EXISTS portfolio_realtime_events (
    Id BIGINT NOT NULL AUTO_INCREMENT,
    ParentUserId INT NOT NULL,
    ChildId INT NOT NULL,
    EventType VARCHAR(30) NOT NULL,
    PayloadJson JSON NOT NULL,
    CreatedAtUtc DATETIME(6) NOT NULL,
    PRIMARY KEY (Id),
    KEY IX_portfolio_realtime_event_age (CreatedAtUtc),
    FOREIGN KEY (ParentUserId) REFERENCES portfolio_Users(Id) ON DELETE CASCADE,
    FOREIGN KEY (ChildId) REFERENCES portfolio_Children(Id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
