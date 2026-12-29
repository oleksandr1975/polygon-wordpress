#!/bin/sh
# Складає файл плагіна dist/polygon-ua.zip, який завантажують у WordPress.
cd "$(dirname "$0")" && mkdir -p dist && rm -f dist/polygon-ua.zip && zip -qrX dist/polygon-ua.zip polygon-ua && ls -l dist/polygon-ua.zip
