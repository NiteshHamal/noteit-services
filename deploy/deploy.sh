#!/bin/bash
# Releases NoteIt to AKS: migrate the database, then roll out the images GitHub Actions built.
# It deploys the commit checked out in each repo, so commit and push first.
# Usage: ./deploy.sh        (the README's one-time setup must be done first)
set -euo pipefail
cd "$(dirname "$0")"
source ./settings.sh

API_TAG=$(git -C .. rev-parse HEAD)
WEB_TAG=$(git -C "${WEB_DIR:-../../noteit-client}" rev-parse HEAD)

# Refuse to touch any other cluster
CONTEXT=$(kubectl config current-context)
if [ "$CONTEXT" != "$AKS" ]; then
    echo "kubectl points at '$CONTEXT', not '$AKS'. Run: az aks get-credentials -g $RG -n $AKS" >&2
    exit 1
fi

# Can the cluster download this image? (built, and the package is public)
check_image() {
    local token
    token=$(curl -fsS "https://ghcr.io/token?scope=repository:niteshhamal/$1:pull" 2>/dev/null | sed -E 's/.*"token":"([^"]+)".*/\1/') || token=""
    if ! curl -fsS -o /dev/null -H "Authorization: Bearer $token" \
        -H "Accept: application/vnd.oci.image.index.v1+json, application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json" \
        "https://ghcr.io/v2/niteshhamal/$1/manifests/$2" 2>/dev/null; then
        echo "Image $1:$2 is not available. Push the commit, wait for the 'Build image' workflow, and make the package public." >&2
        exit 1
    fi
}

render() {
    sed -e "s|__HOST__|$HOST|g" -e "s|__API_TAG__|$API_TAG|g" -e "s|__WEB_TAG__|$WEB_TAG|g" -e "s|__DNS_LABEL__|$DNS_LABEL|g" "$1"
}

echo "== Checking images"
check_image noteit-api "$API_TAG"
check_image noteit-client "$WEB_TAG"

echo "== Migrating the database"
render k8s/00-config.yaml | kubectl apply -f -
kubectl -n noteit delete job noteit-migrate --ignore-not-found
render k8s/10-migrate.yaml | kubectl apply -f -
if ! kubectl -n noteit wait --for=condition=complete job/noteit-migrate --timeout=240s; then
    kubectl -n noteit describe pod -l job-name=noteit-migrate | tail -20
    kubectl -n noteit logs -l job-name=noteit-migrate --tail=50 || true
    echo "Migration failed; the running version was not changed." >&2
    exit 1
fi

echo "== Rolling out"
render k8s/20-api.yaml | kubectl apply -f -
render k8s/30-web.yaml | kubectl apply -f -
kubectl -n noteit rollout status deployment/noteit-api --timeout=300s
kubectl -n noteit rollout status deployment/noteit-web --timeout=300s
echo "Live at https://$HOST (the first HTTPS certificate can take a minute or two)"
