ALTER TABLE assets
    ADD COLUMN last_checked_at DATE NULL AFTER physical_condition,
    ADD COLUMN pic VARCHAR(120) NULL AFTER last_checked_at;

ALTER TABLE pc_details
    ADD COLUMN additional_devices VARCHAR(255) NULL AFTER peripheral_condition;
