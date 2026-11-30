# Supuestos y decisiones

### Usuarios de prueba

Estos usuarios se crean con el script de la base de datos.

| Usuario | Contraseña | Rol | Nombre |
|---|---|---|---|
| admingeneral | Admin123* | Admin | Administrador General |
| laurajimenez | Admin123* | Admin | Laura Jiménez Castro |
| juanperez | Medico123* | Médico | Dr. Juan Pérez Arias |
| marialopez | Medico123* | Médico | Dra. María López Brenes |
| anamoravargas | Paciente123* | Paciente | Ana Mora Vargas |
| carlosrojas | Paciente123* | Paciente | Carlos Rojas Solís |

También se crean 8 citas en los tres estados. Las fechas se calculan a partir del día en que se corre el script, así siempre hay citas pasadas y futuras. Una de las citas es dentro de menos de 24 horas para poder probar que el paciente no la puede cancelar.

### Citas

Cuando un paciente intenta cancelar una cita que es dentro de menos de 24 horas, el sistema responde con el error 403. Lo tomé como una operación que el paciente no tiene permitida, porque el administrador sí la puede hacer. Las 24 horas se pueden cambiar en el archivo Business/.env con la variable CITAS_HORAS_MIN_CANCELACION.

Para los demás errores usé 422 cuando los datos están mal (por ejemplo una fecha en el pasado), 409 cuando hay choque de horario o la cita no está en el estado correcto, y 404 cuando la cita no existe.

En la pantalla el estado Completada se muestra como "Atendido". El médico solo puede marcar como atendidas sus propias citas y solo cuando ya llegó la hora de la cita. El administrador puede pasar una cita a Atendido o a Cancelada.

Para saber cuáles son las citas del médico o del paciente que inició sesión, agregué en Data una ruta que devuelve el id de médico o de paciente de cada usuario. También agregué una ruta para consultar una sola cita, que Business usa para revisar de quién es la cita y en qué estado está antes de cancelarla, cambiarle el estado o eliminarla.

Las listas de citas de un médico o de un paciente ahora responden con una lista vacía cuando no hay citas. Antes daban error 404.

Puse la zona horaria de Costa Rica en PHP y en MySQL. Sin eso, la validación de fechas en el pasado y la de las 24 horas se equivocaban por 6 horas.

El administrador ve todas las citas con paginación y filtros. El médico y el paciente ven solo sus citas, separadas en dos pestañas: Próximas e Historial.

### El médico y los datos del paciente

El médico no puede entrar al catálogo de pacientes, porque el enunciado dice que solo el administrador gestiona pacientes. Pero como el médico necesita conocer a quién atiende, en su agenda tiene un botón "Ver paciente" que muestra la cédula, la edad y el teléfono del paciente, sin poder modificarlos. Solo puede ver a los pacientes que tienen cita con él.

### Pacientes

No se puede eliminar un paciente que tenga citas programadas (error 409). Tampoco se puede eliminar si tiene citas atendidas o canceladas, porque son su historial y la regla RN-07 dice que las citas atendidas no se borran. Si el paciente no tiene ninguna cita, se elimina junto con su usuario.

La cédula se valida igual que en el código original: 9 dígitos, o 12 dígitos empezando con 5 si es DIMEX.

### Administrativos

Al crear un administrativo se guardan el usuario y el administrativo juntos en una transacción, y al eliminarlo se borran los dos. Un administrativo no puede eliminarse a sí mismo. Al editar solo se cambia el nombre y el usuario. El usuario sigue la misma regla que en médicos y pacientes: de 8 a 16 letras minúsculas o números.

### Médicos

En el formulario de médicos la especialidad se escribía como un número. La cambié por una lista desplegable con los nombres de las especialidades. Para eso agregué la ruta /api/especialidades en Data y en Business (solo para el administrador).

### Contraseñas

Las rutas de contraseña quedaron en /api/usuarios y no en /api/auth, porque las rutas de /api/auth no revisan el token. Para cambiar la contraseña propia, el usuario se toma del token y no de un id que mande la pantalla.

El administrador puede resetear la contraseña de otros usuarios, pero no la suya; para eso usa "Cambiar contraseña". Cuando se resetea una contraseña, el usuario tiene que volver a iniciar sesión.

Las contraseñas nuevas siguen la misma regla que al crear un médico: al menos 8 caracteres, con mayúscula, minúscula, número y uno de estos símbolos: # $ @ *.

### Seguridad por roles

En Business hice un middleware que revisa el rol del token en cada ruta y responde 403 si el rol no tiene permiso. En Angular, el authGuard revisa los roles de cada ruta, y el menú y los botones solo aparecen para quien los puede usar.

También corregí que el token de refresco, que no vence, se podía usar como si fuera el token normal. Ahora cada token dice de qué tipo es.

### Cosas que corregí del código original

Al crear un médico o un paciente con datos mal enviados, la respuesta daba error 500 porque faltaba el código de estado. Ahora responde 422.

En Data, el controlador de pacientes usaba RuntimeException sin la barra inicial, y eso daba error.

Modificar un paciente no se validaba en Business, y la fecha de nacimiento aceptaba fechas futuras.

Las rutas de cancelar, cambiar estado y eliminar citas estaban declaradas en Data pero no existían, y daban error 500.

En el docker-compose, la capa Data no tenía acceso a la contraseña de MySQL, y Business no recibía la llave para los tokens.

En Angular, la ruta de pacientes dejaba entrar al médico, y las opciones "Nueva Cita" y "Cancelar Cita" del menú llevaban a páginas que no existían.

También quité archivos que no se usaban: el controlador Token.php de Data (nadie lo llamaba), la versión vieja del componente de médicos (medico-component-v1), un interceptor repetido en la raíz de la app y un archivo de notas (dneg.txt).

### Pruebas

Las pruebas se corren con este comando y son 112 en total:

```
docker compose exec webnegocio vendor/bin/phpunit
```
