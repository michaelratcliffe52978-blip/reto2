# Reto 2: De localhost a producción en la nube

**Equipo:** _(nombres)_  ·  **URL de producción:** `http://IP_O_DOMINIO:PUERTO`  ·  **Módulo:** Despliegue de Aplicaciones Web (CFGS DAW)

Pila desplegada con Docker Compose sobre una VM de la nube privada OpenNebula del centro: Apache + PHP, MySQL y phpMyAdmin.

---

## 1. Investigación de arquitecturas Cloud

### 1.1 Por qué no sirven Netlify, Vercel ni GitHub Pages
Son plataformas **Jamstack/estáticas**: sirven archivos HTML/CSS/JS ya compilados desde una CDN y, como mucho, ejecutan funciones *serverless* efímeras (Vercel/Netlify Functions).

- **No ejecutan contenedores arbitrarios**, así que no pueden levantar un `docker-compose.yml`.
- **No hay servidor Apache/PHP en ejecución continua**: GitHub Pages solo sirve estáticos; las funciones serverless no son un servidor web tradicional.
- **No ofrecen almacenamiento persistente con estado**. El sistema de archivos de una función es efímero, así que un MySQL perdería los datos. Habría que usar una BD externa gestionada, que ya no es nuestra arquitectura.

### 1.2 Comparativa de modelos

| Criterio | IaaS privado (OpenNebula) | IaaS público (AWS EC2 / DigitalOcean) | PaaS de contenedores (Railway / Render / Coolify) |
|---|---|---|---|
| Modelo y control | Control total de la VM vía Sunstone | Control total de la instancia | Plataforma gestionada; abstrae el SO |
| Docker Compose | Nativo tras instalar Docker en la VM | Nativo tras instalar Docker por SSH | Limitado (nativo en Coolify) |
| Persistencia MySQL | Volúmenes Docker en el disco de la VM | Volúmenes Docker o discos EBS | Volúmenes gestionados, a menudo de pago |
| Publicación / URL | IP privada + proxy inverso o redirección de puertos | IP pública elástica + Security Groups | Subdominio HTTPS automático |
| Coste y acceso | Sin coste; recursos del centro | AWS: créditos para cuentas nuevas (hasta 200 USD durante un máximo de 6 meses en el plan gratuito); cuenta nueva obligatoria. DigitalOcean: de pago por uso | Render: plan gratuito, pero el servicio se duerme tras 15 min sin tráfico, sin disco persistente y con BD gratuita limitada a Postgres con caducidad. Railway: de pago por uso |

> Datos comprobados el 3/12/2026 (ver fuentes al final). Estas condiciones cambian con frecuencia.

**Elección: OpenNebula.** Es gratuito y da control total del sistema, y Docker Compose funciona sin adaptar nada. Además es el entorno exigido por el reto y no depende de tarjetas de crédito ni de planes que suspenden por inactividad.

### 1.3 Cuestiones clave

**Equivalencia IaaS (OpenNebula ↔ EC2).** En ambos casos se parte de una *imagen/plantilla* de SO (template en OpenNebula, AMI en AWS), se elige un tamaño de recursos (CPU, RAM, disco), se conecta a una *red virtual* (VNet ↔ VPC/subred) y se inyecta la clave SSH pública mediante *contexto* (OpenNebula) o *key pair* (AWS). Después se administra la VM por SSH como un servidor normal. Cambia quién posee el hardware (el centro frente a Amazon) y el modelo de costes, no el concepto.

**Proxy inverso o mapeo de puertos.** Si varios equipos comparten una única IP pública, el puerto 80/443 solo puede atenderlo un proceso. Hay dos soluciones:
- Un **proxy inverso** (Nginx Proxy Manager, Caddy) escucha en el 80/443 y, según el nombre de dominio de la petición (cabecera `Host`), reenvía el tráfico a la IP interna y el puerto de la VM correspondiente. También centraliza el HTTPS.
- El **mapeo de puertos (NAT)** asigna un puerto externo distinto a cada grupo, que se redirige a su VM.

**Seguridad: phpMyAdmin expuesto.** Dejarlo público con credenciales por defecto permite fuerza bruta, acceso total a la BD, exfiltración o borrado de datos y explotación de vulnerabilidades conocidas. Además, sin HTTPS las credenciales viajan en claro. Mitigaciones aplicadas:
1. phpMyAdmin se publica solo en `127.0.0.1` de la VM y se accede mediante túnel SSH: `ssh -L 8081:localhost:8081 usuario@IP`, y luego `http://localhost:8081`.
2. MySQL **no publica ningún puerto** y vive en una red Docker `internal`.
3. Contraseñas fuertes en `.env`, que no se sube a Git.
4. La aplicación usa un usuario con permisos solo sobre su base de datos, no `root`.
5. Firewall de la VM abierto únicamente para SSH y el puerto web.

---

## 2. Arquitectura desplegada

```mermaid
flowchart LR
    U[Navegador] -->|"HTTP :WEB_PORT"| W
    A[Admin] -->|"túnel SSH → 127.0.0.1:8081"| P
    subgraph VM["VM Debian/Ubuntu · OpenNebula"]
        subgraph FE["red frontend"]
            W["web (Apache+PHP) :80"]
            P["phpMyAdmin :80"]
        end
        subgraph BE["red backend (internal)"]
            D[("db MySQL 8.4 :3306")]
        end
        W --> D
        P --> D
        D --- V[("volumen db_data")]
    end
```

> Si el profesorado exige Draw.io o Excalidraw, reproduce este esquema y exporta la imagen al repositorio.

| Servicio | Puerto expuesto | Redes | Persistencia |
|---|---|---|---|
| web | `WEB_PORT` → 80 | frontend, backend | imagen con el código |
| db | ninguno | backend (internal) | volumen `db_data` |
| phpmyadmin | `127.0.0.1:PMA_PORT` → 80 | frontend, backend | no |

## 3. Guía de despliegue en OpenNebula

```bash
# 1. VM creada en Sunstone; acceso con clave
ssh -i ~/.ssh/id_ed25519 usuario@IP_VM

# 2. Docker Engine + plugin Compose
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER && newgrp docker
sudo systemctl enable --now docker
docker compose version

# 3. Código y secretos
git clone https://github.com/USUARIO/REPO.git ~/reto2 && cd ~/reto2
cp .env.example .env && nano .env          # contraseñas reales; .env está en .gitignore
docker compose up -d --build
docker compose ps
```

**Verificación de persistencia**
```bash
# Insertar datos desde la web (/?add=1) y comprobar
docker volume ls                            # aparece reto2_db_data
docker compose down                         # SIN -v, para no borrar el volumen
docker compose up -d
# Recargar la web: el número de registros se mantiene
```
> `docker compose down -v` **borra los volúmenes**. No lo uses en la demo.

**Publicación:** el puerto `WEB_PORT` asignado al grupo se abre en el firewall de la VM, o se añade el dominio en el proxy inverso del laboratorio. Se comprueba desde otro equipo.

## 4. CI/CD con GitHub Actions (extra)

El workflow `.github/workflows/deploy.yml` se conecta por SSH a la VM en cada `push` a `main`, hace `git pull` y ejecuta `docker compose up -d --build`. Secrets necesarios en GitHub (*Settings → Secrets and variables → Actions*): `VM_HOST`, `VM_PORT`, `VM_USER` y `VM_SSH_KEY` (clave privada dedicada al despliegue, no la personal).

## 5. Estructura del repositorio

```
├── docker-compose.yml
├── Dockerfile
├── .env.example
├── .gitignore
├── src/                    # código de la aplicación
└── .github/workflows/deploy.yml
```

## 6. Fuentes consultadas

- AWS Free Tier (FAQ y condiciones): https://aws.amazon.com/free/faqs/ · https://aws.amazon.com/free/terms
- AWS News Blog, nuevo Free Tier: https://aws.amazon.com/blogs/aws/aws-free-tier-update-new-customers-can-get-started-and-explore-aws-with-up-to-200-in-credits/
- Render, límites del plan gratuito: https://render.com/docs/free
- Documentación de OpenNebula: https://docs.opennebula.io
- Documentación de Docker Compose: https://docs.docker.com/compose/
