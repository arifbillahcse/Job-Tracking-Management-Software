-- Invoice line rate with 4 decimals (v1.27.0), like the old application (DECIMAL(10,4)): a rate such as 3.1250 is kept exactly, so changing the
-- lines of an imported invoice does not change its fee. Only widens the column: every existing value stays as it is.
ALTER TABLE invoice_lines MODIFY rate DECIMAL(10,4) NULL;
