# ==========================================
# Tahap 1: Build Aplikasi dengan Node.js
# ==========================================
FROM node:22.14.0-alpine AS build-stage

WORKDIR /app

COPY package*.json ./
RUN npm ci

ARG VITE_API_BASE_URL=/api
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL

COPY . .
RUN npm run build

# ==========================================
# Tahap 2: Serving Produksi dengan Nginx Unprivileged (Non-Root)
# ==========================================
FROM nginxinc/nginx-unprivileged:1.27.4-alpine AS production-stage

USER root
RUN apk upgrade --no-cache

COPY --chown=nginx:nginx --from=build-stage /app/dist /usr/share/nginx/html
COPY --chown=nginx:nginx nginx.conf /etc/nginx/conf.d/default.conf

USER nginx

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/ >/dev/null || exit 1

CMD ["nginx", "-g", "daemon off;"]
