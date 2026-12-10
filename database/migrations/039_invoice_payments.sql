-- v1.60.0 (client: "I need to record payment. Sometimes people make partial payments"): the payments received on an invoice.
-- Each payment is one row; the balance of an invoice = its Total Due (as an amount owed, whichever way) - the sum of its payments.
-- When the payments reach the Total Due the invoice is marked paid (paid_on = the date of the last payment). Only adds a table;
-- no invoice or job is changed.

CREATE TABLE invoice_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    paid_on DATE NOT NULL,
    note VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_invoice_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_invoice_payments_invoice ON invoice_payments (invoice_id, paid_on);
