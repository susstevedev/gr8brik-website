-- File contains sql to be ran on new site migration

-- Messages

-- Insert the first user, skipping any rows that already exist
INSERT IGNORE INTO message_users (groupid, userid)
SELECT id, userid
FROM message_group
WHERE userid IS NOT NULL;

-- Insert the second user, skipping any rows that already exist
INSERT IGNORE INTO message_users (groupid, userid)
SELECT id, profileid
FROM message_group
WHERE profileid IS NOT NULL;

-- Users and profiles
INSERT INTO user_profiles (userid, picture, banner, twitter, bsky, description)
SELECT id, picture, banner, twitter, bsky, description
FROM users
WHERE deactive IS NULL;

-- Forum thread migration
-- Last active is pretty much broken and I do not want to convert the unix timestamps to a datetime :p
INSERT INTO forum_threads (id, userid, title, created, views, last_active, page, posted_by)
SELECT id, userid, title, timestamp, views, last_active_time, last_page, last_posted
FROM messages
WHERE parent = 0;

-- Forum post migration
INSERT INTO forum_posts (id, thread, userid, content, created, edited)
SELECT id, parent, userid, content, timestamp, edited
FROM messages
WHERE parent != 0;