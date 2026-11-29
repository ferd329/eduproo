CREATE TABLE IF NOT EXISTS courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(100) NOT NULL,
  instructor VARCHAR(120) NOT NULL,
  description TEXT NOT NULL,
  hours SMALLINT UNSIGNED NOT NULL,
  level VARCHAR(30) NOT NULL,
  price DECIMAL(10,2) UNSIGNED NOT NULL,
  status ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_courses_status_category (status, category)
) ENGINE=InnoDB;

INSERT IGNORE INTO courses
  (id, name, category, instructor, description, hours, level, price, status)
VALUES
  (1, 'Química Orgánica I: Fundamentos', 'Química Orgánica', 'Dr. Carlos Mendoza Ruiz', 'Introducción a los compuestos orgánicos, nomenclatura IUPAC, grupos funcionales y reacciones básicas.', 60, 'Principiante', 1800.00, 'activo'),
  (2, 'Química Orgánica II: Reacciones Avanzadas', 'Química Orgánica', 'Dra. Laura Hernández', 'Mecanismos de reacción, síntesis orgánica y estrategias de retrosíntesis.', 70, 'Avanzado', 2200.00, 'activo'),
  (3, 'Química Inorgánica I: Tabla Periódica y Enlace', 'Química Inorgánica', 'Mtro. Andrés García', 'Propiedades periódicas, enlace químico y estructura de los compuestos.', 55, 'Principiante', 1600.00, 'activo'),
  (4, 'Química Inorgánica II: Compuestos y Reacciones', 'Química Inorgánica', 'Dra. Sofía Morales', 'Complejos de coordinación, reactividad inorgánica y aplicaciones.', 65, 'Intermedio', 1900.00, 'activo'),
  (5, 'Laboratorio de Química Orgánica', 'Química Orgánica', 'Mtro. Javier Pérez', 'Técnicas, seguridad, análisis y documentación de prácticas de laboratorio.', 40, 'Intermedio', 2500.00, 'activo'),
  (6, 'Termodinámica Química', 'Química Inorgánica', 'Dra. Elena Torres', 'Energía, equilibrio y espontaneidad aplicados a sistemas químicos.', 50, 'Avanzado', 2100.00, 'activo');