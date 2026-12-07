-- v1.49.0 (client: "paid at delivery should reduce balance due"): Balance due = Total to BH - Paid - Discount - Paid at delivery.
-- Until now Paid at delivery was recorded only. This takes it off the stored Balance due of the jobs whose balance is worked out
-- (they have a Total to BH) and that have a Paid at delivery. Nothing else changes: no column is added or removed, and a job with a typed
-- balance (no Total to BH) is left as it is. To undo by hand: add paid_at_delivery back to balance for the same jobs.
UPDATE jobs SET balance = balance - paid_at_delivery WHERE bh_total IS NOT NULL AND paid_at_delivery IS NOT NULL AND paid_at_delivery <> 0 AND balance IS NOT NULL;
