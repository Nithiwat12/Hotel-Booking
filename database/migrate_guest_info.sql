-- Run once on an existing database (Neon SQL Editor).
ALTER TABLE orders ADD COLUMN IF NOT EXISTS guest_name VARCHAR(100);
ALTER TABLE orders ADD COLUMN IF NOT EXISTS guest_email VARCHAR(255);
