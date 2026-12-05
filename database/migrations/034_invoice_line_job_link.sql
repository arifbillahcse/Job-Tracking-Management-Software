-- Relationships (v1.42.0): link typed invoice lines to their job. A line of an invoice typed on the Invoice / Driver or Invoice / Company form
-- kept only the job number as text; this fills invoice_lines.job_id from it when that number is a job (letter case and outer spaces ignored).
-- Only empty links are filled; nothing is removed or renamed and no column is added.
UPDATE invoice_lines SET job_id = (SELECT j.id FROM jobs j WHERE LOWER(j.job_number) = LOWER(TRIM(invoice_lines.job_number))) WHERE job_id IS NULL AND job_number <> '';
