UPDATE maps SET radar_image_path = 'images/radars/' || name || '.webp'
 WHERE name IN ('de_ancient', 'de_anubis', 'de_dust2', 'de_inferno', 'de_mirage', 'de_nuke');

UPDATE maps SET lower_radar_image_path = 'images/radars/de_nuke_lower.webp' WHERE name = 'de_nuke';

COMMENT ON COLUMN maps.radar_image_path IS 'Radar image relative to public/ (no leading slash). The six bundled images come from the game files (panorama/images/overheadmaps/<map>_radar_psd in pak01_dir.vpk), 1024 x 1024, until the M6 admin upload.';
