# ==============================================================================
# pos-birria Frontend — Multi-stage Build (Vue 3 PWA -> Nginx unprivileged)
# Construye sobre la imagen base con node_modules preinstalado.
# ==============================================================================
ARG BASE_IMAGE=ghcr.io/orvigas/pos-birria-frontend-base:latest
FROM ${BASE_IMAGE} AS builder

COPY . .

ARG VITE_API_BASE_URL=http://api.pos-birria.localhost/api/v1
ARG VITE_APP_NAME="Birriería El Muñeco POS"
ENV VITE_API_BASE_URL=${VITE_API_BASE_URL}
ENV VITE_APP_NAME=${VITE_APP_NAME}

RUN npm run typecheck && npm run build

FROM nginxinc/nginx-unprivileged:1.27-alpine AS production

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=builder /app/dist /usr/share/nginx/html

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1
