-- v1.64.1 (final check): an invoice line keeps a copy of its job's number. Lines of invoices that are not voided, still linked to a job
-- that was renamed before 1.64.1, get the job's current number, so saving the invoice again keeps the line linked to its job.
-- Voided invoices are not touched; nothing is deleted.

UPDATE invoice_lines
   SET job_number = (SELECT j.job_number FROM jobs j WHERE j.id = invoice_lines.job_id)
 WHERE job_id IS NOT NULL
   AND job_number <> (SELECT j2.job_number FROM jobs j2 WHERE j2.id = invoice_lines.job_id)
   AND invoice_id IN (SELECT iv.id FROM invoices iv WHERE iv.voided_at IS NULL);
