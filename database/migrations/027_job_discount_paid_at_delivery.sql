-- Two money fields from the client's sheet "Customer" (v1.31.0):
--   discount           what is taken off the customer's bill; Balance due = Total to BH - Paid - Discount
--   paid_at_delivery   what the customer paid when the job was delivered; recorded only, it does not change Balance due (not yet explained)
-- Only adds columns: existing jobs have neither, so no balance changes. Nothing is removed.
ALTER TABLE jobs ADD COLUMN discount DECIMAL(12,2) NULL;
ALTER TABLE jobs ADD COLUMN paid_at_delivery DECIMAL(12,2) NULL;
