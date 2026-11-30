-- ==========================================================================
--  CitasMedicas - Script de base de datos
--  Se ejecuta completo sobre una base vacía (Docker lo corre automáticamente
--  la primera vez que se crea el volumen de MySQL).
-- ==========================================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS citas_medicas
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE citas_medicas;

-- --------------------------------------------------------------------------
--  Tablas
-- --------------------------------------------------------------------------
CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol_id INT NOT NULL,
    activo BOOLEAN DEFAULT 1,
    tkRef VARCHAR(255),
    FOREIGN KEY (rol_id) REFERENCES roles(id)
);

CREATE TABLE pacientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT, -- Vinculado para login
    cedula VARCHAR(20) NOT NULL UNIQUE,
    nombre_completo VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NOT NULL,
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE especialidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL
);

CREATE TABLE medicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL, -- Vinculado para login
    especialidad_id INT NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    licencia VARCHAR(50) NOT NULL UNIQUE,
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
);

CREATE TABLE administradores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL UNIQUE, -- Vinculado para login
    nombre_completo VARCHAR(150) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE citas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    medico_id INT NOT NULL,
    fecha_hora DATETIME NOT NULL,
    estado ENUM('Programada', 'Completada', 'Cancelada') NOT NULL DEFAULT 'Programada',
    motivo VARCHAR(500), -- RN-06: opcional, máximo 500 caracteres
    FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    FOREIGN KEY (medico_id) REFERENCES medicos(id),
    INDEX idx_citas_medico_fecha (medico_id, fecha_hora, estado),
    INDEX idx_citas_paciente_fecha (paciente_id, fecha_hora, estado),
    INDEX idx_citas_estado (estado)
);

-- --------------------------------------------------------------------------
--  Procedimientos almacenados
-- --------------------------------------------------------------------------
DELIMITER //

-- Agendar cita validando RN-01 (no en el pasado), RN-02 (choque del médico)
-- y RN-03 (choque del paciente).
CREATE PROCEDURE sp_crear_cita(
    IN p_paciente_id INT,
    IN p_medico_id INT,
    IN p_fecha_hora DATETIME,
    IN p_motivo VARCHAR(500),
    OUT p_resultado VARCHAR(100)
)
BEGIN
    IF p_fecha_hora <= NOW() THEN
        SET p_resultado = 'Error: No se puede agendar una cita en el pasado.';
    ELSEIF EXISTS (
        SELECT 1 FROM citas
        WHERE medico_id = p_medico_id
          AND fecha_hora = p_fecha_hora
          AND estado = 'Programada'
    ) THEN
        SET p_resultado = 'Error: El médico ya tiene una cita en ese horario.';
    ELSEIF EXISTS (
        SELECT 1 FROM citas
        WHERE paciente_id = p_paciente_id
          AND fecha_hora = p_fecha_hora
          AND estado = 'Programada'
    ) THEN
        SET p_resultado = 'Error: El paciente ya tiene una cita en ese horario.';
    ELSE
        INSERT INTO citas (paciente_id, medico_id, fecha_hora, motivo)
        VALUES (p_paciente_id, p_medico_id, p_fecha_hora, p_motivo);
        SET p_resultado = 'Cita agendada exitosamente.';
    END IF;
END //

-- Citas de un paciente
CREATE PROCEDURE sp_obtener_citas_paciente(
    IN p_paciente_id INT
)
BEGIN
    SELECT c.id, c.paciente_id, c.medico_id, c.fecha_hora, c.estado, c.motivo,
           p.nombre_completo AS paciente,
           m.nombre_completo AS medico, e.nombre AS especialidad
    FROM citas c
    INNER JOIN pacientes p ON c.paciente_id = p.id
    INNER JOIN medicos m ON c.medico_id = m.id
    INNER JOIN especialidades e ON m.especialidad_id = e.id
    WHERE c.paciente_id = p_paciente_id
    ORDER BY c.fecha_hora DESC;
END //

-- Citas de un médico. Incluye los datos de contacto del paciente para que el
-- médico los consulte (solo de los pacientes que tienen cita con él).
CREATE PROCEDURE sp_obtener_citas_medico(
    IN p_medico_id INT
)
BEGIN
    SELECT c.id, c.paciente_id, c.medico_id, c.fecha_hora, c.estado, c.motivo,
           p.nombre_completo AS paciente,
           p.cedula AS paciente_cedula,
           p.fecha_nacimiento AS paciente_fecha_nacimiento,
           p.telefono AS paciente_telefono,
           m.nombre_completo AS medico, e.nombre AS especialidad
    FROM citas c
    INNER JOIN pacientes p ON c.paciente_id = p.id
    INNER JOIN medicos m ON c.medico_id = m.id
    INNER JOIN especialidades e ON m.especialidad_id = e.id
    WHERE c.medico_id = p_medico_id
    ORDER BY c.fecha_hora DESC;
END //

DELIMITER ;

-- --------------------------------------------------------------------------
--  Catálogos
-- --------------------------------------------------------------------------
INSERT INTO roles (id, nombre) VALUES
    (1, 'Administrador'),
    (2, 'Médico'),
    (3, 'Paciente');

INSERT INTO especialidades (id, nombre) VALUES
    (1, 'Cardiología'),
    (2, 'Dermatología'),
    (3, 'Pediatría');

-- --------------------------------------------------------------------------
--  Datos de prueba (usuarios y contraseñas en SUPUESTOS.md)
--    admin, soporte          -> Admin123*
--    dr.perez, dra.lopez     -> Medico123*
--    ana.mora, carlos.rojas  -> Paciente123*
-- --------------------------------------------------------------------------
INSERT INTO usuarios (id, username, password, rol_id, activo) VALUES
    (1, 'admin',        '$2y$10$UGv7x5MXZqzr80dZWpr2oOFHWrcT29KxJdrkfHhbCl7NQ1CPfv0jy', 1, 1),
    (2, 'soporte',      '$2y$10$UGv7x5MXZqzr80dZWpr2oOFHWrcT29KxJdrkfHhbCl7NQ1CPfv0jy', 1, 1),
    (3, 'dr.perez',     '$2y$10$D0nPEqsdLkSJwUfAD2v/VOglnPzvk60fSGi3M.KL0.8DYldp0wNJO', 2, 1),
    (4, 'dra.lopez',    '$2y$10$D0nPEqsdLkSJwUfAD2v/VOglnPzvk60fSGi3M.KL0.8DYldp0wNJO', 2, 1),
    (5, 'ana.mora',     '$2y$10$yiS9MOMqSMii0Y.2IuUP/.in4WIzQygSDjlye3978UNsuZFSfqX6m', 3, 1),
    (6, 'carlos.rojas', '$2y$10$yiS9MOMqSMii0Y.2IuUP/.in4WIzQygSDjlye3978UNsuZFSfqX6m', 3, 1);

INSERT INTO administradores (id, usuario_id, nombre_completo) VALUES
    (1, 1, 'Administrador General'),
    (2, 2, 'Laura Jiménez Castro');

INSERT INTO medicos (id, usuario_id, especialidad_id, nombre_completo, licencia, telefono) VALUES
    (1, 3, 1, 'Dr. Juan Pérez Arias', 'LIC12345', '8888-1234'),
    (2, 4, 2, 'Dra. María López Brenes', 'LIC67890', '8888-5678');

INSERT INTO pacientes (id, usuario_id, cedula, nombre_completo, fecha_nacimiento, telefono) VALUES
    (1, 5, '1-1111-1111', 'Ana Mora Vargas', '1990-05-12', '7000-1111'),
    (2, 6, '2-2222-2222', 'Carlos Rojas Solís', '1985-09-30', '7000-2222');

-- Citas en distintos estados. Las fechas son relativas al día en que se
-- ejecuta el script para que siempre haya citas futuras y pasadas.
INSERT INTO citas (paciente_id, medico_id, fecha_hora, estado, motivo) VALUES
    (1, 1, TIMESTAMP(CURDATE() + INTERVAL 3 DAY, '09:00:00'),  'Programada', 'Control general'),
    (1, 2, TIMESTAMP(CURDATE() + INTERVAL 5 DAY, '10:30:00'),  'Programada', 'Revisión de un lunar'),
    (2, 1, TIMESTAMP(CURDATE() + INTERVAL 2 DAY, '14:00:00'),  'Programada', 'Dolor en el pecho'),
    (2, 2, DATE_FORMAT(NOW() + INTERVAL 6 HOUR, '%Y-%m-%d %H:00:00'), 'Programada', 'Cita a menos de 24 horas'),
    (1, 1, TIMESTAMP(CURDATE() - INTERVAL 10 DAY, '09:00:00'), 'Completada', 'Chequeo anual'),
    (2, 1, TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '15:00:00'),  'Completada', NULL),
    (2, 2, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '11:00:00'),  'Cancelada',  'Alergia en la piel'),
    (1, 2, TIMESTAMP(CURDATE() + INTERVAL 7 DAY, '15:00:00'),  'Cancelada',  'Seguimiento');
