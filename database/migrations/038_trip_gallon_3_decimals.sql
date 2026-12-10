-- v1.58.0 (client: "gallons must be 3 digits after the point, like 62.347"): the Gallon of a trip entry keeps three decimals.
-- Only widens the column (DECIMAL(10,2) -> DECIMAL(11,3): the same 8 whole digits, one more decimal); every existing value stays as it is.
ALTER TABLE trip_jobs MODIFY gallon DECIMAL(11,3) NULL;
