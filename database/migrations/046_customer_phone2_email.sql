-- v1.86.0 (client: "one more optional phone number box and another field email address"): two optional customer fields.
-- Only adds empty columns; no existing data changes.
ALTER TABLE jobs ADD COLUMN customer_phone_2 VARCHAR(30) NULL;
ALTER TABLE jobs ADD COLUMN customer_email VARCHAR(190) NULL;
