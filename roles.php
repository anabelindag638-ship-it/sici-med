-- SICI-MED · Roles de usuario
-- Ejecuta este script UNA SOLA VEZ en phpMyAdmin (pestaña SQL) sobre la base sici_med.
-- Cada computadora que tenga su propia base de datos debe ejecutarlo.
USE sici_med;

-- 1. Dos columnas nuevas en usuarios: el rol y si la cuenta está activa
ALTER TABLE usuarios
  ADD COLUMN rol ENUM('administrador','personal','empleado') NOT NULL DEFAULT 'empleado' AFTER clinica,
  ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1 AFTER rol;

-- 2. Tu usuario de prueba pasa a ser administrador
UPDATE usuarios SET rol = 'administrador' WHERE email = 'prueba@sicimed.com';

-- 3. Un usuario de prueba por rol (la contraseña de los tres es: Sici2026!)
INSERT INTO usuarios (nombre, email, password, clinica, rol) VALUES
('Administrador Prueba', 'admin@sicimed.com',    '$2y$12$mzRWiVA2Fe0o.I3fEcpui.jCGk/.bCrtb.atjUhu/uoEDsSB6IzH2', 'DIF Municipal Playa del Carmen', 'administrador'),
('Personal Prueba',      'personal@sicimed.com', '$2y$12$mzRWiVA2Fe0o.I3fEcpui.jCGk/.bCrtb.atjUhu/uoEDsSB6IzH2', 'CAPS Luis Donaldo Colosio',     'personal'),
('Empleado Prueba',      'empleado@sicimed.com', '$2y$12$mzRWiVA2Fe0o.I3fEcpui.jCGk/.bCrtb.atjUhu/uoEDsSB6IzH2', 'CAPS Luis Donaldo Colosio',     'empleado');

-- 4. Para dar un rol a un usuario real que ya existe, usa una línea así (cambia el correo y el rol):
-- UPDATE usuarios SET rol = 'administrador' WHERE email = 'correo@ejemplo.com';
-- UPDATE usuarios SET rol = 'personal'      WHERE email = 'maria.elena@caps.gob.mx';

-- 5. Si alguien no puede entrar por la contraseña, restablécela a Sici2026! con esta línea:
-- UPDATE usuarios SET password = '$2y$12$mzRWiVA2Fe0o.I3fEcpui.jCGk/.bCrtb.atjUhu/uoEDsSB6IzH2' WHERE email = 'correo@ejemplo.com';