ALTER TABLE users
    ADD COLUMN points INT UNSIGNED NOT NULL DEFAULT 0 AFTER password;

ALTER TABLE waste_locations
    ADD COLUMN before_photo VARCHAR(255) NULL AFTER location,
    ADD COLUMN after_photo VARCHAR(255) NULL AFTER before_photo;

ALTER TABLE waste_reports
    ADD COLUMN submission_points_awarded TINYINT(1) NOT NULL DEFAULT 0 AFTER report_status,
    ADD COLUMN completion_bonus_awarded TINYINT(1) NOT NULL DEFAULT 0 AFTER submission_points_awarded;

CREATE TABLE report_confirmations (
    report_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_id, user_id),
    KEY idx_report_confirmations_user (user_id),
    CONSTRAINT fk_report_confirmations_report
        FOREIGN KEY (report_id) REFERENCES waste_reports (report_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_report_confirmations_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    report_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user_unread (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_notifications_report
        FOREIGN KEY (report_id) REFERENCES waste_reports (report_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_badges (
    user_id INT NOT NULL,
    badge_key VARCHAR(40) NOT NULL,
    awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, badge_key),
    CONSTRAINT fk_user_badges_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
