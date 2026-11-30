-- Carriers (v1.30.0): the carrier companies a job can be given to, with their phone, address, US DOT and MC number (client sheet "Carrier/Company").
-- A carrier is the same thing as the job's Carrier name, matched by name ignoring letter case (no foreign key), like Companies and Drivers.
-- The carrier list that used to live in Settings is copied into this table the first time it is read; nothing is removed from any job.
CREATE TABLE carriers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    address VARCHAR(190) NULL,
    phone VARCHAR(30) NULL,
    dot_number VARCHAR(30) NULL,
    mc_number VARCHAR(30) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT uq_carriers_name UNIQUE (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
