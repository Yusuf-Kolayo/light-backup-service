# Debug Session: backup-stops-after-first

- Status: OPEN
- Symptom: `cron_backup_all.php` uploads the first database to MEGA, starts the second database, then stops before completing the full loop.
- Expected: all configured databases dump, compress, upload, and clean up successfully.

## Hypotheses

1. The process hits a fatal error outside the `try/catch` block during compression or string handling for the second database.
2. The process is terminated by memory pressure when `file_get_contents()` loads a larger SQL dump into memory.
3. `rclone` hangs or exits in a way that is not currently visible because command timing and raw output are not logged clearly enough.
4. Output formatting without explicit newlines is hiding the real stopping point, making the terminal transcript misleading.
5. A filesystem or permission issue occurs on the second iteration after the first cleanup completes.

## Evidence Plan

- Add per-step debug markers around dump, read, gzip, upload, and cleanup.
- Record dump file sizes and peak memory usage.
- Register a shutdown handler to capture fatal termination details.
- Re-run on the server and compare the last emitted marker with the stopping point.

## Evidence Collected

- `century` completed end-to-end successfully.
- `olamper_eti_osa` reached `dump-finished`, `read-dump`, and `gzip-finished`.
- The second upload emitted `upload-start` but never emitted `upload-finished`.
- The second SQL dump was about `460263466` bytes and was compressed successfully, so the process is not failing before upload.
- Memory dropped back after gzip, so the strongest memory-pressure hypothesis is not currently supported by the latest evidence.

## Hypothesis Status

1. Fatal error outside `try/catch`: not supported by current evidence.
2. Memory pressure during read/compress: weakened; the second file read/compress completed.
3. `rclone` hangs during upload: currently supported by evidence.
4. Missing newlines caused misleading output: rejected.
5. Filesystem issue after first cleanup: not supported by current evidence.

## Applied Debug Fix

- Wrapped the `rclone` upload command with `timeout` so the script cannot block forever on one stalled upload.
- Added explicit timeout reporting to distinguish a stalled upload from a normal command failure.
