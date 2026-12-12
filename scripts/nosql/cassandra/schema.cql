CREATE KEYSPACE IF NOT EXISTS english_admin
WITH replication = {'class': 'NetworkTopologyStrategy', 'datacenter1': 1};

CREATE TABLE IF NOT EXISTS english_admin.preferences (
    space text, user_id bigint, settings text,
    PRIMARY KEY ((space, user_id))
);

CREATE TABLE IF NOT EXISTS english_admin.notification_reads (
    space text, user_id bigint, alert_id bigint, read_at timestamp,
    PRIMARY KEY ((space, user_id), alert_id)
);

CREATE TABLE IF NOT EXISTS english_admin.audit_by_day (
    space text, day_key text, occurred_at timestamp, event_key text, action text,
    PRIMARY KEY ((space, day_key), occurred_at, event_key)
) WITH CLUSTERING ORDER BY (occurred_at DESC, event_key ASC);
