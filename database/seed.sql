-- Optional demo rooms (safe to run more than once). Run AFTER schema.sql in the Neon SQL Editor.
INSERT INTO room (roomid, floor, roomstyle, roomdetail, price, countroom, countuser, star, picture, name) VALUES
 ('R101', '1', 'Standard', 'Cozy room with a queen bed, free Wi-Fi and city view.',            900, 8, 2, 4.0, 'images/standard.svg', 'Soda Standard Room'),
 ('R201', '2', 'Deluxe',   'Spacious deluxe room with balcony, bathtub and breakfast.',       1500, 5, 3, 4.5, 'images/deluxe.svg',   'Soda Deluxe Room'),
 ('R301', '3', 'Suite',    'Top-floor suite with living area, two bedrooms and sea view.',    1900, 2, 4, 5.0, 'images/suite.svg',    'Soda Family Suite')
ON CONFLICT (roomid) DO NOTHING;
