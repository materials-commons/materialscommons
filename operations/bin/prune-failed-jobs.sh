#!/usr/bin/env bash
cd /home/gtarcea/workspace/src/github.com/materials-commons/materialscommons && php artisan queue:prune-failed
