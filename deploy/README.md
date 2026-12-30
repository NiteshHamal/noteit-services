# Deploying NoteIt to Azure Kubernetes Service (AKS)

```
Browser --HTTPS--> Azure Load Balancer --> noteit-web (Caddy: React files, HTTPS certificate)
                                               | /api, /sanctum
                                               v
                                           noteit-api (Laravel, 2-5 pods) --TLS--> Azure Database for MySQL
```

GitHub Actions builds the container images, so Docker is not needed on your computer.

Run every command from this `deploy` folder, in the same terminal window.

## 1. Build the images

Commit and push both repositories to `main`. In each repository on GitHub, wait for **Actions > Build image** to pass.

Then make both packages public so AKS can download them: GitHub profile > **Packages** > `noteit-api` and `noteit-client` >
**Package settings** > **Change visibility**. The images contain the application code, but no passwords or `.env` file.

## 2. Install the tools and sign in

```bash
brew install azure-cli kubectl
az login
az account show --query name -o tsv
```

## 3. Choose a region and VM size

Student subscriptions only allow some regions: Azure Portal > **Policy** > **Assignments** > **Allowed resource deployment
regions**. Set `LOCATION` and `SUFFIX` in `settings.sh`, then check that the VM size is offered to you there:

```bash
source settings.sh
az vm list-skus -l $LOCATION --size Standard_D2 --query "[?length(restrictions)==\`0\`].name" -o tsv
```

If `NODE_SIZE` is not listed, use another D-series size with at least 2 vCPUs and 4 GB of memory (the portal rejects B-series
for the main node pool). Check that its family has quota with `az vm list-usage -l $LOCATION -o table`, then run `source settings.sh` again.

## 4. Create the Azure resources (once)

```bash
for p in ContainerService DBforMySQL Network Compute Storage; do az provider register -n Microsoft.$p --wait; done
az group create -n $RG -l $LOCATION
az aks create -g $RG -n $AKS -l $LOCATION --tier free --node-count 1 --node-vm-size $NODE_SIZE --node-osdisk-size 32 --generate-ssh-keys
az aks get-credentials -g $RG -n $AKS
```

The database:

```bash
DB_PASSWORD="Nt1-$(openssl rand -hex 16)"
az mysql flexible-server create -g $RG -n $MYSQL -l $LOCATION --tier Burstable --sku-name Standard_B1ms --storage-size 32 --admin-user noteitadmin --admin-password "$DB_PASSWORD" --public-access None
az mysql flexible-server db create -g $RG -s $MYSQL -d noteit
```

Let only the cluster's outgoing IP address through the database firewall:

```bash
IP_ID=$(az aks show -g $RG -n $AKS --query "networkProfile.loadBalancerProfile.effectiveOutboundIPs[0].id" -o tsv)
EGRESS_IP=$(az network public-ip show --ids $IP_ID --query ipAddress -o tsv)
az mysql flexible-server firewall-rule create -g $RG -n $MYSQL --rule-name aks --start-ip-address $EGRESS_IP --end-ip-address $EGRESS_IP
```

If the Azure CLI rejects an option, add `--help` to that command: option names change between versions.

The secrets, stored in the cluster and never in Git:

```bash
kubectl create namespace noteit
kubectl -n noteit create secret generic noteit-secrets --from-literal=APP_KEY="$(cd .. && php artisan key:generate --show)" --from-literal=DB_HOST="$MYSQL.mysql.database.azure.com" --from-literal=DB_USERNAME=noteitadmin --from-literal=DB_PASSWORD="$DB_PASSWORD"
```

## 5. Deploy

```bash
./deploy.sh
```

For later releases: commit, push, wait for **Build image**, run `./deploy.sh` again.

## 6. Evidence for the report

```bash
kubectl -n noteit get pods,services,hpa
kubectl -n noteit logs deployment/noteit-api --tail=30
kubectl -n noteit delete pod -l app=noteit-web
kubectl -n noteit get pods -w
```

The third command deletes the web pod (a few seconds of downtime) and the fourth shows Kubernetes replacing it: self-healing.

## 7. Save credit

Pause between sessions, and start again before a demonstration:

```bash
az aks stop -g $RG -n $AKS
az mysql flexible-server stop -g $RG -n $MYSQL
```

```bash
az mysql flexible-server start -g $RG -n $MYSQL
az aks start -g $RG -n $AKS
```

Disks and IP addresses still cost a little while paused, and Azure restarts a stopped MySQL server after 30 days.
When the work has been marked, delete everything, including the data:

```bash
az group delete -n $RG
```

## If something fails

| Problem | Look at |
|---|---|
| `ImagePullBackOff` | The package is not public, or the build failed |
| Migration cannot connect | The firewall rule and the `DB_HOST` value in the secret |
| No HTTPS certificate | `kubectl -n noteit logs deployment/noteit-web` |
| Pod stays `Pending` | `kubectl -n noteit describe pod <name>`: usually not enough CPU or memory on the node |
