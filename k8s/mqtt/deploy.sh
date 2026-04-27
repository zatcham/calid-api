#!/bin/bash
# EMQX MQTT Broker deployment script for K3s
# Portable to DigitalOcean/GCP with minor changes

set -e

NAMESPACE="mqtt"
RELEASE_NAME="emqx"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log() { echo -e "${GREEN}[INFO]${NC} $1"; }
warn() { echo -e "${YELLOW}[WARN]${NC} $1"; }
error() { echo -e "${RED}[ERROR]${NC} $1"; exit 1; }

usage() {
    echo "Usage: $0 [command]"
    echo ""
    echo "Commands:"
    echo "  install     Install EMQX on K3s"
    echo "  upgrade     Upgrade EMQX deployment"
    echo "  uninstall   Remove EMQX deployment"
    echo "  status      Show cluster status"
    echo "  dashboard   Port-forward to dashboard"
    echo "  users       List MQTT users"
    echo "  add-user    Add MQTT user (interactive)"
    echo "  logs        Show EMQX logs"
    echo "  backup      Backup EMQX data"
    echo "  restore     Restore EMQX data"
    exit 1
}

check_deps() {
    command -v kubectl &> /dev/null || error "kubectl not found"
    command -v helm &> /dev/null || error "helm not found"
}

install() {
    log "Adding EMQX Helm repository..."
    helm repo add emqx https://repos.emqx.io/charts
    helm repo update

    log "Creating namespace..."
    kubectl create namespace $NAMESPACE --dry-run=client -o yaml | kubectl apply -f -

    # Prompt for dashboard password
    if ! kubectl get secret emqx-secrets -n $NAMESPACE &> /dev/null; then
        read -sp "Enter EMQX dashboard password: " DASHBOARD_PASS
        echo
        kubectl create secret generic emqx-secrets -n $NAMESPACE \
            --from-literal=EMQX_DASHBOARD_PASSWORD="$DASHBOARD_PASS"
    fi

    log "Installing EMQX..."
    helm install $RELEASE_NAME emqx/emqx \
        -f "$SCRIPT_DIR/emqx-values.yaml" \
        -n $NAMESPACE \
        --wait --timeout 5m

    log "Applying HPA..."
    kubectl apply -f "$SCRIPT_DIR/emqx-hpa.yaml"

    log "EMQX installed successfully!"
    echo ""
    status
}

upgrade() {
    log "Upgrading EMQX..."
    helm upgrade $RELEASE_NAME emqx/emqx \
        -f "$SCRIPT_DIR/emqx-values.yaml" \
        -n $NAMESPACE \
        --wait --timeout 5m
    log "EMQX upgraded!"
}

uninstall() {
    warn "This will delete all MQTT data!"
    read -p "Are you sure? (y/N) " -n 1 -r
    echo
    if [[ $REPLY =~ ^[Yy]$ ]]; then
        helm uninstall $RELEASE_NAME -n $NAMESPACE || true
        kubectl delete namespace $NAMESPACE || true
        log "EMQX uninstalled"
    fi
}

status() {
    log "EMQX Cluster Status:"
    echo ""
    kubectl get pods -n $NAMESPACE -l app.kubernetes.io/name=emqx
    echo ""
    
    log "Services:"
    kubectl get svc -n $NAMESPACE
    echo ""
    
    log "Cluster nodes:"
    kubectl exec -n $NAMESPACE ${RELEASE_NAME}-0 -- emqx_ctl cluster status 2>/dev/null || warn "Cluster not ready yet"
}

dashboard() {
    log "Opening dashboard at http://localhost:18083"
    log "Login: admin / <your-password>"
    kubectl port-forward svc/$RELEASE_NAME -n $NAMESPACE 18083:18083
}

list_users() {
    log "MQTT Users:"
    kubectl exec -n $NAMESPACE ${RELEASE_NAME}-0 -- \
        emqx_ctl authentication list_users password_based:built_in_database
}

add_user() {
    read -p "Username: " username
    read -sp "Password: " password
    echo
    
    kubectl exec -n $NAMESPACE ${RELEASE_NAME}-0 -- \
        emqx_ctl authentication add_user password_based:built_in_database "$username" "$password"
    log "User '$username' created"
}

logs() {
    kubectl logs -n $NAMESPACE -l app.kubernetes.io/name=emqx -f --tail=100
}

backup() {
    BACKUP_FILE="emqx-backup-$(date +%Y%m%d-%H%M%S).tar.gz"
    log "Creating backup: $BACKUP_FILE"
    
    kubectl exec -n $NAMESPACE ${RELEASE_NAME}-0 -- emqx_ctl data export /tmp/backup.tar.gz
    kubectl cp $NAMESPACE/${RELEASE_NAME}-0:/tmp/backup.tar.gz "./$BACKUP_FILE"
    
    log "Backup saved to $BACKUP_FILE"
}

restore() {
    if [ -z "$2" ]; then
        error "Usage: $0 restore <backup-file>"
    fi
    
    BACKUP_FILE="$2"
    [ -f "$BACKUP_FILE" ] || error "Backup file not found: $BACKUP_FILE"
    
    log "Restoring from $BACKUP_FILE..."
    kubectl cp "$BACKUP_FILE" $NAMESPACE/${RELEASE_NAME}-0:/tmp/backup.tar.gz
    kubectl exec -n $NAMESPACE ${RELEASE_NAME}-0 -- emqx_ctl data import /tmp/backup.tar.gz
    
    log "Restore complete"
}

# Main
check_deps

case "${1:-}" in
    install)    install ;;
    upgrade)    upgrade ;;
    uninstall)  uninstall ;;
    status)     status ;;
    dashboard)  dashboard ;;
    users)      list_users ;;
    add-user)   add_user ;;
    logs)       logs ;;
    backup)     backup ;;
    restore)    restore "$@" ;;
    *)          usage ;;
esac
