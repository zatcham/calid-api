# MQTT Broker Deployment (EMQX)

Scalable MQTT broker setup using EMQX, portable across K3s, DigitalOcean, and GCP.

## Quick Start (K3s)

```bash
# Add EMQX Helm repo
helm repo add emqx https://repos.emqx.io/charts
helm repo update

# Create namespace
kubectl create namespace mqtt

# Create secret for dashboard password
kubectl create secret generic emqx-secrets -n mqtt \
  --from-literal=EMQX_DASHBOARD_PASSWORD=your-secure-password

# Install EMQX
helm install emqx emqx/emqx -f emqx-values.yaml -n mqtt

# Apply HPA for autoscaling
kubectl apply -f emqx-hpa.yaml

# Check status
kubectl get pods -n mqtt
```

## Access

### Dashboard
```bash
# Port forward to access dashboard
kubectl port-forward svc/emqx -n mqtt 18083:18083

# Open http://localhost:18083
# Login: admin / <your-password>
```

### MQTT Endpoint
```bash
# Get external IP (if using LoadBalancer)
kubectl get svc emqx -n mqtt

# Or with NodePort on K3s
# mqtt://node-ip:31883
```

## Create MQTT Users

Via Dashboard or API:
```bash
# Port forward to API
kubectl port-forward svc/emqx -n mqtt 18083:18083

# Create user via API
curl -X POST http://localhost:18083/api/v5/authentication/password_based:built_in_database/users \
  -H "Content-Type: application/json" \
  -u admin:your-password \
  -d '{
    "user_id": "calid-api",
    "password": "your-mqtt-password"
  }'

# Create user for sensors (use sensor ID as username)
curl -X POST http://localhost:18083/api/v5/authentication/password_based:built_in_database/users \
  -H "Content-Type: application/json" \
  -u admin:your-password \
  -d '{
    "user_id": "sensor-001",
    "password": "sensor-secret"
  }'
```

## Topic ACL (Authorization)

Create authorization rules in Dashboard → Access Control → Authorization:

```json
{
  "rules": [
    {
      "topic": "sensors/${username}/+",
      "action": "publish",
      "permission": "allow"
    },
    {
      "topic": "sensors/+/+",
      "action": "subscribe",
      "permission": "allow",
      "who": ["calid-api"]
    }
  ]
}
```

## Migration to Cloud

### DigitalOcean Kubernetes (DOKS)

```bash
# Same helm install, just update values:
# - Change storageClassName to "do-block-storage"
# - LoadBalancer works natively

helm install emqx emqx/emqx -f emqx-values.yaml -n mqtt \
  --set persistence.storageClassName=do-block-storage
```

### Google Kubernetes Engine (GKE)

```bash
# Same helm install, just update values:
# - Change storageClassName to "standard" or "premium-rwo"
# - LoadBalancer works natively

helm install emqx emqx/emqx -f emqx-values.yaml -n mqtt \
  --set persistence.storageClassName=standard
```

## Monitoring

### Prometheus Metrics
EMQX exposes metrics at `:18083/api/v5/prometheus/stats`

```yaml
# ServiceMonitor for Prometheus Operator
apiVersion: monitoring.coreos.com/v1
kind: ServiceMonitor
metadata:
  name: emqx
  namespace: mqtt
spec:
  selector:
    matchLabels:
      app.kubernetes.io/name: emqx
  endpoints:
  - port: dashboard
    path: /api/v5/prometheus/stats
    interval: 30s
```

## Scaling Guidelines

| Users/Sensors | Replicas | Memory per pod | CPU per pod |
|---------------|----------|----------------|-------------|
| < 1,000       | 2        | 256Mi          | 250m        |
| 1,000-10,000  | 3        | 512Mi          | 500m        |
| 10,000-50,000 | 5        | 1Gi            | 1000m       |
| 50,000+       | 6+       | 2Gi            | 2000m       |

## Backup & Restore

```bash
# Backup built-in database (users, ACLs)
kubectl exec -n mqtt emqx-0 -- emqx_ctl data export /tmp/backup.tar.gz
kubectl cp mqtt/emqx-0:/tmp/backup.tar.gz ./emqx-backup.tar.gz

# Restore
kubectl cp ./emqx-backup.tar.gz mqtt/emqx-0:/tmp/backup.tar.gz
kubectl exec -n mqtt emqx-0 -- emqx_ctl data import /tmp/backup.tar.gz
```

## Troubleshooting

```bash
# Check cluster status
kubectl exec -n mqtt emqx-0 -- emqx_ctl cluster status

# Check connected clients
kubectl exec -n mqtt emqx-0 -- emqx_ctl clients list

# View logs
kubectl logs -n mqtt emqx-0 -f

# Check metrics
kubectl exec -n mqtt emqx-0 -- emqx_ctl metrics
```
