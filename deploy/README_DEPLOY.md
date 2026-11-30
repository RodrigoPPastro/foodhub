# Publicar o FOOD HUB (custo zero até o 1º cliente pagante)

Plano: **Oracle Cloud "Always Free"** para demonstração e piloto → ao fechar o 1º cliente pago, migrar para um servidor
pago pequeno (o custo sai da receita). O código não muda: o mesmo `instalar_servidor.sh` serve nos dois.

## 1. Criar o servidor (Oracle Cloud, ~20 min)
1. Crie a conta em cloud.oracle.com (pede cartão só para verificar; o plano *Always Free* não cobra).
2. Compute → Instances → **Create instance**: imagem **Ubuntu 22.04/24.04**, shape **VM.Standard.A1.Flex** (Arm, 2 OCPU / 12 GB) — ou o AMD "Micro" se o Arm estiver sem vaga na região.
3. Baixe a chave SSH que o Oracle gera (sem ela você perde o acesso).
4. Rede (VCN) → Security List → **Ingress Rules**: libere TCP **80** e **443** (origem `0.0.0.0/0`). O Oracle tem esse firewall além do do servidor.
5. Conecte: `ssh -i sua-chave.key ubuntu@IP_DO_SERVIDOR`

> Cuidado: o Oracle pode **recolher** VMs gratuitas ociosas e a conta grátis pode ser encerrada. Por isso o backup externo (passo 4) é obrigatório, e o piloto com cliente real deve ir para o servidor pago.

## 2. Instalar (1 comando)
```
sudo apt-get update && sudo apt-get install -y git
git clone https://github.com/RodrigoPPastro/foodhub.git && cd foodhub
sudo bash deploy/instalar_servidor.sh _ voce@email.com        # sem domínio: acessa pelo IP, em HTTP
# com domínio (DNS já apontando para o IP):
# sudo bash deploy/instalar_servidor.sh app.seudominio.com.br voce@email.com   (emite o HTTPS sozinho)
```
Ele instala Nginx + PHP + MariaDB, cria o banco com usuário próprio e senha aleatória, bloqueia o acesso web a
`src/`, `config/`, `database/`, `tests/`, liga firewall + fail2ban e agenda o backup diário.

Depois:
```
sudo php /var/www/foodhub-app/database/seed_central.php voce@email.com "Seu Nome"   # administrador da Central
```
Entre em `http://IP/foodhub/public/central/login.php`. **Troque a senha do `master` da empresa demo** (ele vem com `Master1!`).

## 3. Domínio (só quando for mostrar para o primeiro interessado)
- Registre em registro.br (≈ R$ 40/ano para .com.br). Crie um registro **A** `app` → IP do servidor.
- Rode de novo: `sudo bash deploy/instalar_servidor.sh app.seudominio.com.br voce@email.com` (HTTPS grátis, Let's Encrypt, renova sozinho).
- Edite `/etc/nginx/sites-available/foodhub` e libere a Central só para o seu IP (bloco comentado) → `sudo nginx -t && sudo systemctl reload nginx`.

## 4. Backup FORA do servidor (obrigatório)
O banco é copiado todo dia às 03:17 (14 dias no servidor). Para enviar para fora, configure um destino grátis:
Backblaze B2 (10 GB grátis), Google Drive ou o Object Storage do próprio Oracle.
```
sudo rclone config                        # crie um "remote", ex.: nome b2
sudo tee /etc/foodhub-backup.conf >/dev/null <<'CFG'
RCLONE_REMOTE="b2:nome-do-bucket/foodhub"
SENHA_BACKUP="uma frase longa e secreta (guarde num gerenciador de senhas!)"
CFG
sudo chmod 600 /etc/foodhub-backup.conf
sudo foodhub-backup                       # rode agora e confira o arquivo no destino
```
**Teste a restauração** (`foodhub-restaurar arquivo.sql.gz.enc`) uma vez por mês, num servidor de teste. Backup sem teste não vale.
Perdeu a `SENHA_BACKUP` = perdeu os backups.

## 5. Atualizar o sistema depois
```
cd /var/www/foodhub-app && sudo git pull
# se vier uma migração nova em database/migracao_*.sql: faça backup (sudo foodhub-backup) e rode-a: sudo mysql foodhub < database/migracao_xxx.sql
```

## 6. Mudar para servidor pago (ao fechar o 1º cliente)
1. Contrate uma VPS pequena (2 GB RAM basta no início) e rode o mesmo `instalar_servidor.sh`.
2. No servidor antigo: `sudo foodhub-backup`; no novo: `sudo foodhub-restaurar <arquivo>` (copie também `public/uploads/`).
3. Aponte o DNS para o IP novo e desligue o antigo.

## Limites do plano grátis para ficar de olho
Oracle: VM ociosa pode ser reclamada; sem SLA; 1 região. Let's Encrypt: ok. Backup externo: cota do destino.
Se um desses virar problema, é sinal de que já passou da hora do servidor pago.

## Checklist de segurança antes de qualquer cliente real
- [ ] Senha do `master` demo trocada e login padrão `client` removido (ou empresa demo suspensa)
- [ ] HTTPS ativo e Central restrita ao seu IP
- [ ] Backup externo funcionando e **restauração testada**
- [ ] `config/database.local.php` só legível por root/www-data (o instalador já faz)
- [ ] Termo de uso / política de privacidade (LGPD) combinados com cada cliente
