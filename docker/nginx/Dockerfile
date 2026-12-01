FROM nginx:stable-alpine AS base

COPY docker/nginx/nginx.conf /etc/nginx/conf.d/default.conf
WORKDIR /app

FROM base AS prod

COPY public/ /app/public/

FROM base AS dev
