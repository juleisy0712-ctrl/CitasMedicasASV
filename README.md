# CitasMedicas

Aplicación para administrar las citas de un centro médico, hecha en tres capas.

| Capa | Tecnología | Puerto |
|---|---|---|
| Base de datos | MySQL | 3307 |
| Data | PHP con Slim y Eloquent | 8080 |
| Business | PHP con Slim y JWT | 9090 |
| Presentation | Angular con Angular Material | 4200 |

Los usuarios para probar y las decisiones que tomé están en el archivo SUPUESTOS.md.

### Qué se necesita

Docker Desktop y Node.js versión 24.

### Cómo levantar la aplicación

Primero hay que crear los archivos de configuración copiando los de ejemplo. En Windows:

```
Copy-Item db_password.txt.example db_password.txt
Copy-Item Business\.env.example Business\.env
```

En Mac o Linux:

```
cp db_password.txt.example db_password.txt
cp Business/.env.example Business/.env
```

Después se levanta el backend con Docker. La primera vez se crea la base de datos con los datos de prueba, y tarda unos 30 segundos.

```
docker compose up -d --build
```

Por último, en otra terminal, se levanta el frontend:

```
cd Presentation
corepack enable
pnpm install
pnpm start
```

Si ya se tiene instalado el Angular CLI de forma global, en lugar de pnpm start se puede usar ng s -o, que además abre el navegador.

La aplicación queda en http://localhost:4200 y se puede entrar con el usuario admingeneral y la contraseña Admin123*.

### Pruebas

```
docker compose exec webnegocio vendor/bin/phpunit
```

### Volver a los datos iniciales

La base de datos solo se crea cuando está vacía. Para empezar de cero, en Windows:

```
docker compose down
Remove-Item -Recurse -Force .\mysql
docker compose up -d --build
```

En Mac o Linux se cambia la segunda línea por rm -rf mysql.
