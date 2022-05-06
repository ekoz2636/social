#!/usr/bin/env bash

mkdir /etc/nginx/ssl -p && \
openssl req -x509 -nodes -newkey rsa:2048 -days 1\
    -keyout '/etc/nginx/ssl/nginx-selfsigned.key' \
    -out '/etc/nginx/ssl/nginx-selfsigned.crt' \
    -subj '/CN=social.local' && \
nginx -g 'daemon off;';