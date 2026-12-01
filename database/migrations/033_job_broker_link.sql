-- Relationships, step 3 (v1.38.0): a real link from a job to its broker company. jobs.broker_id points at the Companies list. The broker NAME on
-- the job stays exactly as it is; the id is added beside it and filled from the name (letter case ignored). A job whose broker is not in the
-- list keeps broker_id empty and works as before. Nothing is removed or renamed.
ALTER TABLE jobs ADD COLUMN broker_id INT UNSIGNED NULL;
CREATE INDEX idx_jobs_broker_id ON jobs (broker_id);
UPDATE jobs SET broker_id = (SELECT c.id FROM companies c WHERE LOWER(c.name) = LOWER(jobs.broker)) WHERE broker IS NOT NULL AND broker <> '';
