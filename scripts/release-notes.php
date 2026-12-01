<?php

// GitHub, before the upload: the titles of the commits between the version online
// and the new one, written to resources/changes.json of the build.
// Usage: git log --no-merges --format=%s FROM..TO | php scripts/release-notes.php
$titles = preg_split('/\R/u', mb_scrub((string) stream_get_contents(STDIN))) ?: [];
$titles = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim($t), 0, 160), $titles), fn ($t) => $t !== '')));
echo json_encode(array_slice($titles, 0, 20), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
