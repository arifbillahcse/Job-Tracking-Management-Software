-- v1.62.0 (client, on a job's Paid / Balance due: "here also I want payment record; sometimes the customer pays some money and keeps
-- paying, to reduce the balance due"): the payments a customer makes on a job, one row each. Recording a payment adds it to the job's
-- Paid, so the Balance due (Total to BH - Paid - Discount - Paid at delivery) goes down; removing one takes it off again.
-- Only adds a table; no job is changed (what is in Paid today stays as it is).

CREATE TABLE job_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    job_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    paid_on DATE NOT NULL,
    note VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_job_payments_job FOREIGN KEY (job_id) REFERENCES jobs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_job_payments_job ON job_payments (job_id, paid_on);
