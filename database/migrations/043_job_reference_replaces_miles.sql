-- v1.69.0 (client: "replace the field Miles with Reference; we don't need miles"): a job gets a free-text Reference (up to 100
-- characters), and every Miles value already typed is copied into it, so nothing typed is lost. From 1.69.0 the app reads and writes
-- only Reference. The old miles column is kept exactly as it was (not dropped), so this can be undone; the app no longer uses it.
-- The copy writes the number as typed: 593.00 becomes 593 and 12.50 becomes 12.5 (same result on MySQL/MariaDB and SQLite).

ALTER TABLE jobs ADD COLUMN reference VARCHAR(100) NULL;
UPDATE jobs SET reference = miles WHERE miles IS NOT NULL AND reference IS NULL;
UPDATE jobs SET reference = SUBSTR(reference, 1, LENGTH(reference) - 3) WHERE miles IS NOT NULL AND reference LIKE '%.00';
UPDATE jobs SET reference = SUBSTR(reference, 1, LENGTH(reference) - 1) WHERE miles IS NOT NULL AND reference LIKE '%.%0';
