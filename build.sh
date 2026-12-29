#!/bin/sh
# Складає файл плагіна dist/rss-for-polygon-ua.zip, який завантажують у WordPress.
cd "$(dirname "$0")" && mkdir -p dist && rm -f dist/rss-for-polygon-ua.zip && zip -qrX dist/rss-for-polygon-ua.zip rss-for-polygon-ua && ls -l dist/rss-for-polygon-ua.zip
