#!/bin/sh
set -eu

test "$(id -u)" = 1000
test "$(stat -c %u:%a /workspace)" = 1000:755
test ! -e .env
umask 077
touch .env /run/filedrop/mysql /run/broker/rabbitmq
mkdir vendor storage/app/private/documents
touch storage/app/private/documents/example.pdf
test "$(stat -c %a .env)" = 600
