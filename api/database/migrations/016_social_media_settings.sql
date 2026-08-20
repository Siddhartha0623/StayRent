-- StayRent Migration 016: Social media settings
-- Adds social media URL settings to platform_settings (key-value table).
-- Idempotent: uses INSERT IGNORE to avoid duplicates.

INSERT IGNORE INTO platform_settings (setting_key, setting_value, setting_type, description)
VALUES
    ('social_facebook_url',  NULL, 'string', 'Facebook page URL'),
    ('social_instagram_url', NULL, 'string', 'Instagram profile URL'),
    ('social_youtube_url',   NULL, 'string', 'YouTube channel URL'),
    ('social_linkedin_url',  NULL, 'string', 'LinkedIn company/profile URL'),
    ('social_twitter_url',   NULL, 'string', 'Twitter/X profile URL');
