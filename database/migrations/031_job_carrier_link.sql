-- A real link from a job to its carrier (v1.36.0, client: "a relationship between Company, Driver, Broker, Customer, Job, Trip, Invoice"; step 1).
-- jobs.carrier_id points at the Carriers list. The carrier NAME on the job stays exactly as it is (what was typed / printed); the id is added
-- beside it and filled from the name (letter case ignored). A job whose carrier name is not in the list keeps carrier_id empty and works as
-- before. Nothing is removed or renamed.
ALTER TABLE jobs ADD COLUMN carrier_id INT UNSIGNED NULL;
CREATE INDEX idx_jobs_carrier_id ON jobs (carrier_id);
UPDATE jobs SET carrier_id = (SELECT c.id FROM carriers c WHERE LOWER(c.name) = LOWER(jobs.carrier_name)) WHERE carrier_name IS NOT NULL AND carrier_name <> '';
