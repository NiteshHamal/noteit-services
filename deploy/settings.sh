# Names used by the README commands and deploy.sh. No passwords belong here.
# SUFFIX makes the public names unique: lower-case letters and digits only.
SUFFIX=nh2026
LOCATION=spaincentral
NODE_SIZE=Standard_D2s_v4

RG=noteit-rg
AKS=noteit-aks
MYSQL=noteit-mysql-$SUFFIX
DNS_LABEL=noteit-$SUFFIX
HOST=$DNS_LABEL.$LOCATION.cloudapp.azure.com
