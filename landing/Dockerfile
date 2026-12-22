# ==============================================================================
# pos-birria Landing — Multi-stage Build (Vue 3 -> Nginx unprivileged)
# Construye sobre la imagen base con node_modules preinstalado.
# ==============================================================================
ARG BASE_IMAGE=ghcr.io/orvigas/pos-birria-landing-base:latest
FROM ${BASE_IMAGE} AS builder

COPY . .

ARG VITE_API_BASE_URL=/api/v1
ENV VITE_API_BASE_URL=${VITE_API_BASE_URL}

RUN npm run typecheck && npm run build

FROM nginxinc/nginx-unprivileged:1.27-alpine AS production

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=builder /app/dist /usr/share/nginx/html

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1
