#!/usr/bin/env bash
#
# Calid API - Background Tasks Runner
# ====================================
# Manages all background jobs, workers, and scheduled tasks
#
# Usage:
#   ./bin/tasks.sh start [service]    Start all or specific service
#   ./bin/tasks.sh stop [service]     Stop all or specific service
#   ./bin/tasks.sh status             Show status of all services
#   ./bin/tasks.sh logs [service]     Tail logs for a service
#   ./bin/tasks.sh run-once           Run all one-time tasks (cron jobs)
#   ./bin/tasks.sh install-cron       Install crontab entries
#
# Services:
#   mqtt          - MQTT sensor data listener
#   messenger     - Symfony Messenger async worker
#   all           - All background services
#

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
PID_DIR="$PROJECT_DIR/var/pids"
LOG_DIR="$PROJECT_DIR/var/log"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Ensure directories exist
mkdir -p "$PID_DIR" "$LOG_DIR"

# ============================================================================
# Helper Functions
# ============================================================================

log_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

log_success() {
    echo -e "${GREEN}[OK]${NC} $1"
}

log_warn() {
    echo -e "${YELLOW}[WARN]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

is_running() {
    local pid_file="$1"
    if [ -f "$pid_file" ]; then
        local pid=$(cat "$pid_file")
        if ps -p "$pid" > /dev/null 2>&1; then
            return 0
        fi
    fi
    return 1
}

get_pid() {
    local pid_file="$1"
    if [ -f "$pid_file" ]; then
        cat "$pid_file"
    fi
}

# ============================================================================
# Service: MQTT Listener
# ============================================================================

start_mqtt() {
    local pid_file="$PID_DIR/mqtt.pid"
    local log_file="$LOG_DIR/mqtt.log"
    
    if is_running "$pid_file"; then
        log_warn "MQTT listener already running (PID: $(get_pid "$pid_file"))"
        return 0
    fi
    
    log_info "Starting MQTT listener..."
    cd "$PROJECT_DIR"
    nohup php bin/console app:mqtt:listen >> "$log_file" 2>&1 &
    echo $! > "$pid_file"
    sleep 1
    
    if is_running "$pid_file"; then
        log_success "MQTT listener started (PID: $(get_pid "$pid_file"))"
    else
        log_error "Failed to start MQTT listener"
        return 1
    fi
}

stop_mqtt() {
    local pid_file="$PID_DIR/mqtt.pid"
    
    if ! is_running "$pid_file"; then
        log_warn "MQTT listener not running"
        rm -f "$pid_file"
        return 0
    fi
    
    local pid=$(get_pid "$pid_file")
    log_info "Stopping MQTT listener (PID: $pid)..."
    kill "$pid" 2>/dev/null || true
    
    # Wait for graceful shutdown
    for i in {1..10}; do
        if ! ps -p "$pid" > /dev/null 2>&1; then
            break
        fi
        sleep 1
    done
    
    # Force kill if still running
    if ps -p "$pid" > /dev/null 2>&1; then
        kill -9 "$pid" 2>/dev/null || true
    fi
    
    rm -f "$pid_file"
    log_success "MQTT listener stopped"
}

# ============================================================================
# Service: Messenger Worker
# ============================================================================

start_messenger() {
    local pid_file="$PID_DIR/messenger.pid"
    local log_file="$LOG_DIR/messenger.log"
    
    if is_running "$pid_file"; then
        log_warn "Messenger worker already running (PID: $(get_pid "$pid_file"))"
        return 0
    fi
    
    log_info "Starting Messenger worker..."
    cd "$PROJECT_DIR"
    nohup php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M >> "$log_file" 2>&1 &
    echo $! > "$pid_file"
    sleep 1
    
    if is_running "$pid_file"; then
        log_success "Messenger worker started (PID: $(get_pid "$pid_file"))"
    else
        log_error "Failed to start Messenger worker"
        return 1
    fi
}

stop_messenger() {
    local pid_file="$PID_DIR/messenger.pid"
    
    if ! is_running "$pid_file"; then
        log_warn "Messenger worker not running"
        rm -f "$pid_file"
        return 0
    fi
    
    local pid=$(get_pid "$pid_file")
    log_info "Stopping Messenger worker (PID: $pid)..."
    kill "$pid" 2>/dev/null || true
    
    for i in {1..10}; do
        if ! ps -p "$pid" > /dev/null 2>&1; then
            break
        fi
        sleep 1
    done
    
    if ps -p "$pid" > /dev/null 2>&1; then
        kill -9 "$pid" 2>/dev/null || true
    fi
    
    rm -f "$pid_file"
    log_success "Messenger worker stopped"
}

# ============================================================================
# Scheduled Tasks (Cron Jobs)
# ============================================================================

run_scheduled_tasks() {
    log_info "Running scheduled tasks..."
    cd "$PROJECT_DIR"
    
    echo ""
    log_info "1/5 - Cleaning up expired 2FA data..."
    php bin/console app:2fa:cleanup --no-interaction || log_warn "2FA cleanup had issues"
    
    echo ""
    log_info "2/5 - Updating sensor status..."
    php bin/console app:update-sensor-status --no-interaction || log_warn "Sensor status update had issues"
    
    echo ""
    log_info "3/5 - Processing subscription renewals..."
    php bin/console app:subscriptions:process-renewal --no-interaction || log_warn "Subscription renewal had issues"
    
    echo ""
    log_info "4/5 - Processing subscription billing..."
    php bin/console app:subscriptions:process-billing --no-interaction || log_warn "Subscription billing had issues"
    
    echo ""
    log_info "5/5 - Pruning old data..."
    php bin/console app:data-prune --no-interaction || log_warn "Data prune had issues"
    
    echo ""
    log_success "Scheduled tasks complete"
}

# Individual task runners
run_2fa_cleanup() {
    log_info "Running 2FA cleanup..."
    cd "$PROJECT_DIR"
    php bin/console app:2fa:cleanup --no-interaction
}

run_sensor_status() {
    log_info "Updating sensor status..."
    cd "$PROJECT_DIR"
    php bin/console app:update-sensor-status --no-interaction
}

run_subscription_renewal() {
    log_info "Processing subscription renewals..."
    cd "$PROJECT_DIR"
    php bin/console app:subscriptions:process-renewal --no-interaction
}

run_subscription_billing() {
    log_info "Processing subscription billing..."
    cd "$PROJECT_DIR"
    php bin/console app:subscriptions:process-billing --no-interaction
}

run_data_prune() {
    log_info "Pruning old data..."
    cd "$PROJECT_DIR"
    php bin/console app:data-prune --no-interaction
}

run_messenger_failed() {
    log_info "Retrying failed messages..."
    cd "$PROJECT_DIR"
    php bin/console messenger:failed:retry --no-interaction || true
}

# ============================================================================
# Crontab Installation
# ============================================================================

install_cron() {
    log_info "Installing crontab entries..."
    
    local cron_file=$(mktemp)
    local php_bin=$(which php)
    local console="$PROJECT_DIR/bin/console"
    
    # Preserve existing crontab
    crontab -l > "$cron_file" 2>/dev/null || true
    
    # Remove old Calid entries
    sed -i.bak '/# CALID-API/d' "$cron_file"
    sed -i.bak '/app:2fa:cleanup/d' "$cron_file"
    sed -i.bak '/app:update-sensor-status/d' "$cron_file"
    sed -i.bak '/app:subscriptions/d' "$cron_file"
    sed -i.bak '/app:data-prune/d' "$cron_file"
    
    # Add new entries
    cat >> "$cron_file" << EOF

# CALID-API Background Tasks
# ==========================

# Clean up expired 2FA codes and trusted devices (every hour)
0 * * * * cd $PROJECT_DIR && $php_bin $console app:2fa:cleanup --no-interaction >> $LOG_DIR/cron-2fa.log 2>&1

# Update sensor online/offline status (every 5 minutes)
*/5 * * * * cd $PROJECT_DIR && $php_bin $console app:update-sensor-status --no-interaction >> $LOG_DIR/cron-sensor.log 2>&1

# Process subscription renewals (daily at 1 AM)
0 1 * * * cd $PROJECT_DIR && $php_bin $console app:subscriptions:process-renewal --no-interaction >> $LOG_DIR/cron-renewal.log 2>&1

# Process subscription billing (daily at 2 AM)
0 2 * * * cd $PROJECT_DIR && $php_bin $console app:subscriptions:process-billing --no-interaction >> $LOG_DIR/cron-billing.log 2>&1

# Prune old data from InfluxDB (daily at 3 AM)
0 3 * * * cd $PROJECT_DIR && $php_bin $console app:data-prune --no-interaction >> $LOG_DIR/cron-prune.log 2>&1

# Retry failed messenger jobs (every 30 minutes)
*/30 * * * * cd $PROJECT_DIR && $php_bin $console messenger:failed:retry --no-interaction >> $LOG_DIR/cron-messenger.log 2>&1

EOF
    
    crontab "$cron_file"
    rm -f "$cron_file" "$cron_file.bak"
    
    log_success "Crontab installed"
    echo ""
    log_info "Current crontab:"
    crontab -l | grep -A 20 "CALID-API"
}

uninstall_cron() {
    log_info "Removing crontab entries..."
    
    local cron_file=$(mktemp)
    crontab -l > "$cron_file" 2>/dev/null || true
    
    # Remove Calid entries
    sed -i.bak '/# CALID-API/,/^$/d' "$cron_file"
    sed -i.bak '/app:2fa:cleanup/d' "$cron_file"
    sed -i.bak '/app:update-sensor-status/d' "$cron_file"
    sed -i.bak '/app:subscriptions/d' "$cron_file"
    sed -i.bak '/app:data-prune/d' "$cron_file"
    sed -i.bak '/messenger:failed/d' "$cron_file"
    
    crontab "$cron_file"
    rm -f "$cron_file" "$cron_file.bak"
    
    log_success "Crontab entries removed"
}

# ============================================================================
# Status and Logs
# ============================================================================

show_status() {
    echo ""
    echo "═══════════════════════════════════════════════════════════"
    echo "  Calid API - Background Services Status"
    echo "═══════════════════════════════════════════════════════════"
    echo ""
    
    # MQTT
    if is_running "$PID_DIR/mqtt.pid"; then
        echo -e "  MQTT Listener:     ${GREEN}● Running${NC} (PID: $(get_pid "$PID_DIR/mqtt.pid"))"
    else
        echo -e "  MQTT Listener:     ${RED}○ Stopped${NC}"
    fi
    
    # Messenger
    if is_running "$PID_DIR/messenger.pid"; then
        echo -e "  Messenger Worker:  ${GREEN}● Running${NC} (PID: $(get_pid "$PID_DIR/messenger.pid"))"
    else
        echo -e "  Messenger Worker:  ${RED}○ Stopped${NC}"
    fi
    
    echo ""
    echo "───────────────────────────────────────────────────────────"
    echo "  Scheduled Tasks (Cron)"
    echo "───────────────────────────────────────────────────────────"
    
    if crontab -l 2>/dev/null | grep -q "CALID-API"; then
        echo -e "  Crontab:           ${GREEN}● Installed${NC}"
        echo ""
        echo "  Schedule:"
        echo "    • 2FA Cleanup:          Every hour"
        echo "    • Sensor Status:        Every 5 minutes"
        echo "    • Subscription Renewal: Daily at 1 AM"
        echo "    • Subscription Billing: Daily at 2 AM"
        echo "    • Data Prune:           Daily at 3 AM"
        echo "    • Retry Failed Jobs:    Every 30 minutes"
    else
        echo -e "  Crontab:           ${YELLOW}○ Not installed${NC}"
        echo "    Run: ./bin/tasks.sh install-cron"
    fi
    
    echo ""
    echo "───────────────────────────────────────────────────────────"
    echo "  Log Files"
    echo "───────────────────────────────────────────────────────────"
    echo "    • MQTT:      $LOG_DIR/mqtt.log"
    echo "    • Messenger: $LOG_DIR/messenger.log"
    echo "    • Cron logs: $LOG_DIR/cron-*.log"
    echo ""
}

show_logs() {
    local service="$1"
    local lines="${2:-50}"
    
    case "$service" in
        mqtt)
            tail -f "$LOG_DIR/mqtt.log"
            ;;
        messenger)
            tail -f "$LOG_DIR/messenger.log"
            ;;
        cron|cron-*)
            tail -f "$LOG_DIR"/cron-*.log
            ;;
        all|"")
            tail -f "$LOG_DIR"/*.log
            ;;
        *)
            log_error "Unknown service: $service"
            echo "Available: mqtt, messenger, cron, all"
            exit 1
            ;;
    esac
}

# ============================================================================
# Main Commands
# ============================================================================

start_all() {
    echo ""
    log_info "Starting all background services..."
    echo ""
    start_mqtt
    start_messenger
    echo ""
    log_success "All services started"
    show_status
}

stop_all() {
    echo ""
    log_info "Stopping all background services..."
    echo ""
    stop_mqtt
    stop_messenger
    echo ""
    log_success "All services stopped"
}

restart_all() {
    stop_all
    sleep 2
    start_all
}

# ============================================================================
# CLI Entry Point
# ============================================================================

show_help() {
    echo ""
    echo "Calid API - Background Tasks Manager"
    echo "====================================="
    echo ""
    echo "Usage: $0 <command> [options]"
    echo ""
    echo "Commands:"
    echo "  start [service]      Start background services (mqtt, messenger, all)"
    echo "  stop [service]       Stop background services"
    echo "  restart [service]    Restart background services"
    echo "  status               Show status of all services"
    echo "  logs [service]       Tail logs (mqtt, messenger, cron, all)"
    echo ""
    echo "  run-once             Run all scheduled tasks once"
    echo "  run:2fa-cleanup      Run 2FA cleanup"
    echo "  run:sensor-status    Update sensor status"
    echo "  run:renewal          Process subscription renewals"
    echo "  run:billing          Process subscription billing"
    echo "  run:prune            Prune old data"
    echo "  run:failed           Retry failed messenger jobs"
    echo ""
    echo "  install-cron         Install crontab entries"
    echo "  uninstall-cron       Remove crontab entries"
    echo ""
    echo "Examples:"
    echo "  $0 start             # Start all services"
    echo "  $0 start mqtt        # Start only MQTT listener"
    echo "  $0 logs mqtt         # Tail MQTT logs"
    echo "  $0 run-once          # Run all cron jobs now"
    echo ""
}

main() {
    local command="${1:-help}"
    local service="${2:-all}"
    
    case "$command" in
        start)
            case "$service" in
                mqtt) start_mqtt ;;
                messenger) start_messenger ;;
                all) start_all ;;
                *) log_error "Unknown service: $service"; exit 1 ;;
            esac
            ;;
        stop)
            case "$service" in
                mqtt) stop_mqtt ;;
                messenger) stop_messenger ;;
                all) stop_all ;;
                *) log_error "Unknown service: $service"; exit 1 ;;
            esac
            ;;
        restart)
            case "$service" in
                mqtt) stop_mqtt; sleep 1; start_mqtt ;;
                messenger) stop_messenger; sleep 1; start_messenger ;;
                all) restart_all ;;
                *) log_error "Unknown service: $service"; exit 1 ;;
            esac
            ;;
        status)
            show_status
            ;;
        logs)
            show_logs "$service"
            ;;
        run-once)
            run_scheduled_tasks
            ;;
        run:2fa-cleanup)
            run_2fa_cleanup
            ;;
        run:sensor-status)
            run_sensor_status
            ;;
        run:renewal)
            run_subscription_renewal
            ;;
        run:billing)
            run_subscription_billing
            ;;
        run:prune)
            run_data_prune
            ;;
        run:failed)
            run_messenger_failed
            ;;
        install-cron)
            install_cron
            ;;
        uninstall-cron)
            uninstall_cron
            ;;
        help|--help|-h)
            show_help
            ;;
        *)
            log_error "Unknown command: $command"
            show_help
            exit 1
            ;;
    esac
}

main "$@"
