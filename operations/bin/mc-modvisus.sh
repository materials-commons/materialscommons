#!/usr/bin/env sh
IMAGE=docker.io/visus/mod_visus_x86_64:latest
DATASETS=/mcfs/data/materialscommons/__visus/datasets
RUNNING=$(podman ps --format="{{.Names}}" | grep "mc-modvisus")
if [ "${RUNNING}" != "mc-modvisus" ]; then
   podman run --rm --detach --publish 8092:80 --name mc-modvisus -v $DATASETS:/datasets $IMAGE > /tmp/podman.out.txt 2>&1
fi
