-- Trip mileage and the collection columns (v1.34.0, client sheet "Trip": Begins date, Ends date, Mile start, Mile ends, Total mileage, Mileage per
-- gallon = Total mileage / Total gallons; and on the lines: To BH, Zelle, BH collected, Foreman collected, ..., Gallon).
--   trips.mile_start, trips.mile_end   the odometer at the start and at the end; the total mileage is worked out from them
--   trip_jobs.zelle / bh_collected / foreman_collected   amounts of a line, stored as typed (not part of "Total expenses")
--   trip_jobs.gallon                                      gallons of fuel of a line; the trip's miles per gallon = total mileage / total gallons
-- Only adds columns: nothing existing is changed, and no existing column is removed.
ALTER TABLE trips ADD COLUMN mile_start DECIMAL(10,2) NULL;
ALTER TABLE trips ADD COLUMN mile_end DECIMAL(10,2) NULL;
ALTER TABLE trip_jobs ADD COLUMN zelle DECIMAL(12,2) NULL;
ALTER TABLE trip_jobs ADD COLUMN bh_collected DECIMAL(12,2) NULL;
ALTER TABLE trip_jobs ADD COLUMN foreman_collected DECIMAL(12,2) NULL;
ALTER TABLE trip_jobs ADD COLUMN gallon DECIMAL(10,2) NULL;
