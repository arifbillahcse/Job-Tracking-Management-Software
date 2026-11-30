-- The "Original" amount of a closing-sheet line (v1.32.0, client sheet "invoice / closing sheet": Job #, Customer name, From, To, A.CF, Rate,
-- Balance due, Original, Remarks). A second amount kept on the line and shown beside the Bal. Due; it is not part of any sum.
-- Only adds a column: existing lines have none.
ALTER TABLE invoice_lines ADD COLUMN original DECIMAL(12,2) NULL;
