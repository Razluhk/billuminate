# Guía de Zirpi

[English](guide.md) · [Deutsch](guide.de.md) · [Français](guide.fr.md) · Español · [Polski](guide.pl.md)

Lo esencial en español: instalar Zirpi, leer una factura, pagarla y llevarla a
una hoja de cálculo. Todos los detalles están en la [guía en inglés](guide.md).

## Instalar Zirpi

Necesita Nextcloud 33 a 35, PHP 8.2 o posterior (el propio Nextcloud 35 exige
PHP 8.3) y la aplicación Viewer, que viene con Nextcloud y está activada de
serie. Zirpi no añade tablas a la base de datos y no necesita Java, otros programas ni tareas cron.

**Desde la tienda de aplicaciones.** Es igual en cualquier Nextcloud:

1. Inicie sesión como administrador, haga clic en su imagen arriba a la derecha y
   abra **Aplicaciones**.
2. Busque «Zirpi» y haga clic en **Descargar y activar**.
3. Abra **Archivos** y haga clic en una factura XML. Eso es todo, no hay nada que
   configurar.

<details>
<summary>En la línea de comandos</summary>

En la carpeta de su Nextcloud, aquí en Debian o
Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

El usuario es el de su servidor web: `www-data` en Debian y Ubuntu, `apache` en
Fedora y CentOS, `http` en Arch, `wwwrun` en openSUSE.

</details>

<details>
<summary>A mano, sin la tienda de aplicaciones</summary>

**Sin la tienda de aplicaciones,** si el servidor no puede acceder a ella:
descargue `zirpi-1.7.0.tar.gz` desde las
[releases](https://github.com/Razluhk/zirpi/releases) y descomprímalo en la
carpeta `apps`:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

No se salte la línea `chown`: sin ella, Nextcloud no podrá actualizar ni eliminar
la aplicación más adelante. Si su `config.php` indica una carpeta propia para las
aplicaciones añadidas (`apps_paths`), use esa en lugar de `apps`.

**Sin línea de comandos,** por ejemplo en un alojamiento compartido: descomprima
el paquete en su ordenador, suba la carpeta `zirpi` a la carpeta `apps` de su
Nextcloud y active Zirpi en **Aplicaciones**.

</details>

<details>
<summary>Docker, All-in-One y snap</summary>

La tienda de aplicaciones también funciona ahí. En la línea de comandos:

| Su Nextcloud | Comando |
|---|---|
| Imagen de Docker | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| snap | `sudo nextcloud.occ app:install zirpi` |

En la primera línea, `nextcloud` es el nombre de su contenedor; lo muestra
`docker ps`. En la imagen de Docker, un paquete descomprimido a mano va en `custom_apps`, no en
`apps`.

</details>

### Actualizar y eliminar

- **Actualizar:** en **Aplicaciones**, como las demás, o con
  `occ app:update zirpi`. ¿La instaló a mano? Borre la carpeta `apps/zirpi`,
  descomprima el nuevo paquete como arriba y ejecute `occ upgrade`.
- **Eliminar:** en **Aplicaciones** o con `occ app:remove zirpi`. Sus facturas se
  quedan como están.

`occ` equivale aquí a la forma larga, por ejemplo `sudo -E -u www-data php occ`.

## Abrir una factura

Zirpi no tiene icono en el menú de aplicaciones. Todo ocurre en **Archivos**.

- **Factura XML** (Facturae, XRechnung, Peppol, FatturaPA, KSeF, ebInterface):
  haga clic en ella y se abre en forma legible. También las facturas Facturae
  firmadas (`.xsig`).
- **PDF con una factura dentro** (Factur-X, ZUGFeRD 2): un clic sigue abriendo el
  PDF. Para leer la factura, abra el menú del archivo (los tres puntos) y elija
  **Mostrar factura electrónica**.
- **Enlace público:** alguien sin cuenta, por ejemplo su asesoría, puede leer la
  factura si el enlace permite la descarga.

## Leer la factura

![Una factura en Zirpi: el importe a pagar en una tarjeta oscura a la derecha, vendedor y comprador uno al lado del otro, las líneas debajo](screenshots/invoice-light.png)

- **La tarjeta de la derecha** muestra el importe a pagar y cuándo vence. Un clic
  muestra el cálculo. El trazo de color indica la situación: rojo si está vencida,
  verde si es un abono.
- **Vendedor y comprador** se despliegan con un clic, con dirección e
  identificadores.
- **Las pestañas** llevan a las líneas, a los totales y el pago, a más datos y a
  los anexos.
- **Comparar con el PDF** pone el PDF junto a la factura en una pantalla grande.
  Comprobar que ambos dicen lo mismo le corresponde a usted.
- **Imprimir** da una versión clara en A4. **Rayos X** añade a cada campo su número
  en la norma europea, útil para hablar de un campo concreto.

## Pagar

Haga clic en **Rellenar una transferencia** debajo de la factura. Beneficiario,
IBAN, BIC, importe y concepto aparecen al lado, uno por línea. Un clic copia el
valor y solo queda pegarlo en su aplicación bancaria.

Para una transferencia sencilla en euros, Zirpi muestra también un GiroCode, un
código QR que las aplicaciones bancarias leen sobre todo en Alemania y Austria.

**Compare siempre el beneficiario, el IBAN y el importe con la factura antes de
pagar.** Zirpi muestra lo que dice la factura, no puede saber si es auténtica.

## Llevar facturas a una hoja de cálculo

- **Una factura:** haga clic en **Exportar CSV** debajo de la factura abierta.
- **Varias facturas:** seleccione al menos tres en **Archivos** y elija
  **Exportar datos de factura (CSV)** en la parte superior de la lista. Obtiene una
  fila por factura.

El archivo se abre en Excel o LibreOffice. No sustituye a la factura original:
consérvela.

## Si algo no va bien

**¿No aparece «Mostrar factura electrónica», o un clic en el archivo XML abre el
editor de texto?**

- El archivo no contiene una factura electrónica. Muchas facturas PDF son un
  simple PDF, sin datos.
- El formato no es compatible, o el archivo está dañado o cifrado.
- El archivo es demasiado grande: más de 20 MB en XML, más de 50 MB en PDF.
- El archivo se compartió con usted sin permiso de descarga.
- La comprobación aún no ha terminado. Espere un minuto y recargue la página.
- ¿No se abre ninguna factura? Quizá la aplicación Viewer esté desactivada.

¿Una factura se muestra mal? Cuéntelo en el
[registro de incidencias](https://github.com/Razluhk/zirpi/issues), a ser posible
en inglés. **Nunca adjunte una factura real.**

## Conviene saber

- Zirpi solo lee. No modifica ningún archivo, no guarda contenido de facturas y no
  envía nada a servicios externos.
- No comprueba si la factura cumple las normas ni verifica su firma.
- No sirve para la conservación legal de facturas ni ofrece asesoramiento fiscal o
  jurídico.
