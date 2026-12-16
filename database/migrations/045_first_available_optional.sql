-- v1.77.0 (client: "some jobs don't have an available date; it needs to be optional / TBA"): the 1st available date may be empty (TBA).
-- Only allows NULL; every existing date stays as it is. The index on (status, first_available_date) is dropped and made again
-- around the change (no effect on MySQL/MariaDB data; the test database needs it to rebuild the column).
DROP INDEX idx_jobs_status_available ON jobs;
ALTER TABLE jobs MODIFY first_available_date DATE NULL;
CREATE INDEX idx_jobs_status_available ON jobs (status, first_available_date);
