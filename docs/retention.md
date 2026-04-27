## Data retention, downsampling, and GDPR deletion

- Per-data-type retention is configured via `retention_policy` rows (data_type, retention_days, aggregation_interval).
- `app:data-prune` reads these policies; run with `--data-type <type>` to prune a single data type or `--user <id>` to perform a GDPR delete for a user (optionally combined with `--data-type`).
- `DataAggregationService` uses `aggregation_interval` to downsample historical points into the aggregated bucket; update policies to change windows.
