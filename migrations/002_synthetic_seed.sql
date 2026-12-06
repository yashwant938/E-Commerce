-- ============================================================================
-- Migration 002: Synthetic Reference Data Seed (Zero Real PII / Zero Live Secrets)
-- Note: Provision an initial admin account at deploy time via a generated bcrypt hash
--       (never commit reusable production admin credentials into Git).
-- ============================================================================

INSERT IGNORE INTO `locations` (`location_id`, `location_name`) VALUES
  (1, 'Delhi'),
  (2, 'Mumbai'),
  (3, 'Bangalore'),
  (4, 'Kolkata'),
  (5, 'Chennai'),
  (6, 'Ahmedabad'),
  (7, 'Hyderabad'),
  (8, 'Pune'),
  (9, 'Surat'),
  (10, 'Kanpur');

INSERT IGNORE INTO `amenity` (`amenity_id`, `amenity_name`) VALUES
  (1, 'Bathtub'),
  (2, 'TV'),
  (3, 'Board Games'),
  (4, 'Dryer'),
  (5, 'Ethernet Connection'),
  (6, 'Exercise Equipment'),
  (7, 'Air Conditioning'),
  (8, 'Ceiling Fan'),
  (9, 'Heating');
