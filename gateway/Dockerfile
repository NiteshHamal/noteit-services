# NoteIt API gateway: the single public entry point.
# Sends everything to the core (Laravel) app, rate-limits sign-in and the API,
# adds X-Request-ID, and never exposes /api/internal/*.
FROM nginxinc/nginx-unprivileged:1.29-alpine

COPY default.conf.template /etc/nginx/templates/default.conf.template
COPY --chmod=0755 15-resolver.envsh /docker-entrypoint.d/15-resolver.envsh

ENV CORE_UPSTREAM=core:8080 \
    GATEWAY_TRUSTED_PROXIES=10.0.0.0/8 \
    GATEWAY_RATE_LIMIT=20r/s \
    GATEWAY_RATE_BURST=40 \
    GATEWAY_AUTH_RATE_LIMIT=10r/m \
    GATEWAY_AUTH_RATE_BURST=5

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=3s --retries=3 CMD wget -qO- http://127.0.0.1:8080/gateway/health || exit 1
