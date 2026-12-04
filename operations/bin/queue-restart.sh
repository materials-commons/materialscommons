#!/usr/bin/env bash
cd /home/gtarcea/workspace/src/github.com/materials-commons/materialscommons && php artisan queue:restart
supervisorctl start 'laravel-globus-worker:*'
supervisorctl start 'laravel-spreadsheets-worker:*'
supervisorctl start 'laravel-worker:*'
supervisorctl start 'laravel-scripts-worker:*'
