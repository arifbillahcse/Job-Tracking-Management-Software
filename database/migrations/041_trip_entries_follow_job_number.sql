-- v1.63.0 (client: "when I edit and enter a new job id, after going to the trip it shows the old one"): a trip entry keeps a copy of its
-- job's number. Entries whose copy is out of date (the job was renamed before 1.63.0) get the job's current number. Nothing is deleted;
-- entries without a job, or whose job no longer exists, are left as they are. From 1.63.0 the app keeps the copy up to date itself.

UPDATE trip_jobs
   SET job_number = (SELECT j.job_number FROM jobs j WHERE j.id = trip_jobs.job_id)
 WHERE job_id IS NOT NULL
   AND job_number <> (SELECT j2.job_number FROM jobs j2 WHERE j2.id = trip_jobs.job_id);
