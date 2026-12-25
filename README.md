# esanweb/sentinel-php

SDK de Sentinel para PHP 8.3+ con cURL y mbstring. Compatible con Laravel 12 y 13, Symfony 7.4 y 8.x y PHP sin framework.

## Instalación con Composer

Cuando Packagist ya incluya el paquete, basta con el comando de instalación. Mientras se tramita el alta, configura primero el repositorio público una vez en la raíz de tu aplicación:

```sh
composer config repositories.sentinel vcs https://github.com/Esanweb-Digital/sentinel-php
```

Instala el SDK:

```sh
composer require esanweb/sentinel-php
```

En Sentinel genera una clave de **servidor** para el proyecto. Añade a las variables de entorno de la aplicación:

```dotenv
SENTINEL_URL=https://sentinel.example.org
SENTINEL_API_KEY=snt_live_REEMPLAZAR
```

Usa la URL base, sin añadir la ruta de ingesta. Nunca incluyas una clave real en Git. Sin URL o clave, el SDK no enviará eventos. La revocación en Sentinel impide aceptar eventos futuros con esa clave.

Opcionalmente define `SENTINEL_ENVIRONMENT=production` y `SENTINEL_RELEASE=1.2.3`. Por defecto se usa el entorno del framework. Si tienes configuración cacheada, actualízala y reinicia tus procesos persistentes.

## Laravel 12 y 13

El proveedor se descubre mediante Composer y se conecta a `reportable`. Respeta las excepciones ignoradas por Laravel. Si has desactivado el descubrimiento, registra `Esanweb\Sentinel\Laravel\SentinelServiceProvider::class` en `bootstrap/providers.php`. Para probar en Tinker:

```php
report(new RuntimeException('Prueba desde Laravel'));
```

Si la aplicación ya reporta la excepción, evita capturarla manualmente una segunda vez. Para mensajes de diagnóstico previos puedes inyectar `Esanweb\Sentinel\Client` y usar `breadcrumb`. El proveedor registra el cliente con ámbito de petición o trabajo.

## Symfony 7.4 y 8.x

Symfony Flex registra el bundle y sus servicios al instalar el paquete. Si no usas Flex, añade una entrada al array de `config/bundles.php`:

```php
Esanweb\Sentinel\SentinelBundle::class => ['all' => true],
```

El suscriptor observa `kernel.exception` y `console.error`. Si migras desde la integración manual 0.1, retira las definiciones anteriores de Client y ExceptionSubscriber en services.yaml al activar el bundle.

Verifica el registro con `php bin/console debug:event-dispatcher kernel.exception`. En procesos persistentes limpia los breadcrumbs al finalizar cada unidad de trabajo.

## PHP sin framework y captura explícita

```php
use Esanweb\Sentinel\Client;

require __DIR__.'/vendor/autoload.php';

$sentinel = new Client(
    endpoint: getenv('SENTINEL_URL'),
    apiKey: getenv('SENTINEL_API_KEY'),
    environment: 'staging',
    release: '1.0.0',
);

$sentinel->breadcrumb('Carrito confirmado', 'checkout');
try {
    throw new RuntimeException('Prueba de integración');
} catch (Throwable $error) {
    $sentinel->captureException($error, [
        'tags' => ['module' => 'checkout'],
        'user_id' => 'user-42',
        'context' => ['currency' => 'EUR'],
        'url' => '/checkout',
        'method' => 'POST',
    ]);
    // Conserva aquí la política de errores de tu aplicación.
}
```

No se envían automáticamente argumentos de funciones, cabeceras, cuerpo HTTP, cookies ni variables de entorno. Usa identificadores seudónimos. Los filtros no pueden reconocer todos los secretos contenidos en texto libre.

## Actualizar

```sh
composer show esanweb/sentinel-php
composer update esanweb/sentinel-php
```

Si usaste el repositorio VCS, conserva la entrada de `composer.json` para instalaciones reproducibles. Cuando el paquete esté en Packagist puedes retirarla con `composer config --unset repositories.sentinel` y ejecutar `composer update esanweb/sentinel-php`.

Revisa los cambios de `composer.lock` y despliega con `composer install`. Para cambiar de versión mayor revisa primero [el historial](CHANGELOG.md). El transporte es síncrono, con 500 ms de conexión y un máximo total de 1500 ms. Un fallo de envío devuelve `false` y permite continuar al manejador de la aplicación.
