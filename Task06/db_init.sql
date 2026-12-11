-- SQLite database for a car service station (STO).
-- Monetary values are stored in kopecks; date/time values use local station time.
PRAGMA foreign_keys = ON;

BEGIN;
DROP VIEW IF EXISTS completed_work_report;
DROP TABLE IF EXISTS completed_works;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS work_shifts;
DROP TABLE IF EXISTS master_services;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS masters;

CREATE TABLE masters (
    id INTEGER PRIMARY KEY,
    last_name TEXT NOT NULL CHECK (length(trim(last_name)) > 0),
    first_name TEXT NOT NULL CHECK (length(trim(first_name)) > 0),
    patronymic TEXT NOT NULL DEFAULT '',
    hired_on TEXT NOT NULL DEFAULT (date('now', 'localtime'))
        CHECK (date(hired_on, '+0 days') IS hired_on),
    dismissed_on TEXT
        CHECK (dismissed_on IS NULL OR
               (date(dismissed_on, '+0 days') IS dismissed_on AND dismissed_on >= hired_on)),
    commission_percent REAL NOT NULL CHECK (commission_percent BETWEEN 0 AND 100)
) STRICT;

CREATE TABLE services (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE CHECK (length(trim(name)) > 0),
    duration_minutes INTEGER NOT NULL CHECK (duration_minutes BETWEEN 1 AND 1440),
    price_kopecks INTEGER NOT NULL CHECK (price_kopecks >= 0)
) STRICT;

-- The pair identifies the qualification of a particular master for a service.
CREATE TABLE master_services (
    master_id INTEGER NOT NULL REFERENCES masters(id) ON DELETE RESTRICT,
    service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    PRIMARY KEY (master_id, service_id)
) STRICT, WITHOUT ROWID;

CREATE TABLE work_shifts (
    id INTEGER PRIMARY KEY,
    master_id INTEGER NOT NULL REFERENCES masters(id) ON DELETE RESTRICT,
    starts_at TEXT NOT NULL CHECK (strftime('%Y-%m-%d %H:%M', starts_at, '+0 minutes') IS starts_at),
    ends_at TEXT NOT NULL CHECK (strftime('%Y-%m-%d %H:%M', ends_at, '+0 minutes') IS ends_at),
    CHECK (starts_at < ends_at)
) STRICT;

-- One reservation covers one service. A client may reserve several services
-- in consecutive slots. Cancellation keeps the history and frees the slot.
CREATE TABLE appointments (
    id INTEGER PRIMARY KEY,
    master_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    starts_at TEXT NOT NULL CHECK (strftime('%Y-%m-%d %H:%M', starts_at, '+0 minutes') IS starts_at),
    ends_at TEXT NOT NULL CHECK (strftime('%Y-%m-%d %H:%M', ends_at, '+0 minutes') IS ends_at),
    customer_name TEXT NOT NULL CHECK (length(trim(customer_name)) > 0),
    customer_phone TEXT NOT NULL DEFAULT '',
    is_cancelled INTEGER NOT NULL DEFAULT 0 CHECK (is_cancelled IN (0, 1)),
    CHECK (starts_at < ends_at),
    FOREIGN KEY (master_id, service_id)
        REFERENCES master_services(master_id, service_id) ON DELETE RESTRICT
) STRICT;

-- Actual work is recorded independently of the booking. A walk-in has no appointment.
-- Price and commission are snapshots so subsequent changes do not alter past pay.
CREATE TABLE completed_works (
    id INTEGER PRIMARY KEY,
    master_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    appointment_id INTEGER UNIQUE REFERENCES appointments(id) ON DELETE RESTRICT,
    performed_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%d %H:%M', 'now', 'localtime'))
        CHECK (strftime('%Y-%m-%d %H:%M', performed_at, '+0 minutes') IS performed_at),
    price_kopecks INTEGER NOT NULL CHECK (price_kopecks >= 0),
    commission_percent REAL NOT NULL CHECK (commission_percent BETWEEN 0 AND 100),
    FOREIGN KEY (master_id, service_id)
        REFERENCES master_services(master_id, service_id) ON DELETE RESTRICT
) STRICT;

CREATE INDEX masters_name_idx ON masters(last_name, first_name, patronymic);
CREATE INDEX master_services_service_idx ON master_services(service_id);
CREATE INDEX work_shifts_master_time_idx ON work_shifts(master_id, starts_at, ends_at);
CREATE INDEX appointments_master_time_idx ON appointments(master_id, starts_at, ends_at)
    WHERE is_cancelled = 0;
CREATE INDEX appointments_qualification_idx ON appointments(master_id, service_id);
CREATE INDEX completed_works_master_time_idx ON completed_works(master_id, performed_at);
CREATE INDEX completed_works_qualification_idx ON completed_works(master_id, service_id);

-- A historical master is dismissed by updating dismissed_on, without removing records.
-- The dismissal date is the last day of employment.
CREATE TRIGGER master_employment_guard
BEFORE UPDATE OF hired_on, dismissed_on ON masters
BEGIN
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM work_shifts AS w
        WHERE w.master_id = OLD.id
          AND (date(w.starts_at) < NEW.hired_on
               OR (NEW.dismissed_on IS NOT NULL AND date(w.ends_at, '-1 minute') > NEW.dismissed_on))
    ) OR EXISTS (
        SELECT 1 FROM completed_works AS c
        WHERE c.master_id = OLD.id
          AND (date(c.performed_at) < NEW.hired_on
               OR (NEW.dismissed_on IS NOT NULL AND date(c.performed_at) > NEW.dismissed_on))
    ) THEN RAISE(ABORT, 'Employment dates exclude existing shifts or completed work') END;
END;

-- Intervals are half-open: a shift or appointment may start exactly when another ends.
CREATE TRIGGER shift_insert_guard
BEFORE INSERT ON work_shifts
BEGIN
    SELECT CASE WHEN NOT EXISTS (
        SELECT 1 FROM masters AS m
        WHERE m.id = NEW.master_id
          AND m.hired_on <= date(NEW.starts_at)
          AND (m.dismissed_on IS NULL OR date(NEW.ends_at, '-1 minute') <= m.dismissed_on)
    ) THEN RAISE(ABORT, 'Shift is outside employment dates') END;
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM work_shifts AS w
        WHERE w.master_id = NEW.master_id
          AND w.starts_at < NEW.ends_at AND w.ends_at > NEW.starts_at
    ) THEN RAISE(ABORT, 'Shifts overlap') END;
END;

CREATE TRIGGER shift_update_guard
BEFORE UPDATE ON work_shifts
BEGIN
    SELECT CASE WHEN NOT EXISTS (
        SELECT 1 FROM masters AS m
        WHERE m.id = NEW.master_id
          AND m.hired_on <= date(NEW.starts_at)
          AND (m.dismissed_on IS NULL OR date(NEW.ends_at, '-1 minute') <= m.dismissed_on)
    ) THEN RAISE(ABORT, 'Shift is outside employment dates') END;
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM work_shifts AS w
        WHERE w.master_id = NEW.master_id AND w.id <> OLD.id
          AND w.starts_at < NEW.ends_at AND w.ends_at > NEW.starts_at
    ) THEN RAISE(ABORT, 'Shifts overlap') END;
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.master_id = OLD.master_id AND a.is_cancelled = 0
          AND a.starts_at >= OLD.starts_at AND a.ends_at <= OLD.ends_at
          AND (a.master_id <> NEW.master_id OR a.starts_at < NEW.starts_at OR a.ends_at > NEW.ends_at)
    ) THEN RAISE(ABORT, 'Shift contains reservations') END;
END;

CREATE TRIGGER shift_delete_guard
BEFORE DELETE ON work_shifts
BEGIN
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.master_id = OLD.master_id AND a.is_cancelled = 0
          AND a.starts_at >= OLD.starts_at AND a.ends_at <= OLD.ends_at
    ) THEN RAISE(ABORT, 'Shift contains reservations') END;
END;

CREATE TRIGGER appointment_insert_guard
BEFORE INSERT ON appointments
BEGIN
    SELECT CASE WHEN NEW.is_cancelled = 0 AND NOT EXISTS (
        SELECT 1 FROM work_shifts AS w
        WHERE w.master_id = NEW.master_id
          AND w.starts_at <= NEW.starts_at AND w.ends_at >= NEW.ends_at
    ) THEN RAISE(ABORT, 'Appointment is outside the work schedule') END;
    SELECT CASE WHEN NEW.is_cancelled = 0
        AND (unixepoch(NEW.ends_at) - unixepoch(NEW.starts_at)) <> 60 * (
            SELECT duration_minutes FROM services WHERE id = NEW.service_id
        )
    THEN RAISE(ABORT, 'Appointment duration differs from service duration') END;
    SELECT CASE WHEN NEW.is_cancelled = 0 AND EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.master_id = NEW.master_id AND a.is_cancelled = 0
          AND a.starts_at < NEW.ends_at AND a.ends_at > NEW.starts_at
    ) THEN RAISE(ABORT, 'Appointment overlaps an existing reservation') END;
END;

CREATE TRIGGER appointment_update_guard
BEFORE UPDATE ON appointments
BEGIN
    SELECT CASE WHEN EXISTS (
        SELECT 1 FROM completed_works AS c WHERE c.appointment_id = OLD.id
    ) AND (NEW.is_cancelled = 1 OR NEW.master_id <> OLD.master_id
           OR NEW.service_id <> OLD.service_id OR NEW.starts_at <> OLD.starts_at
           OR NEW.ends_at <> OLD.ends_at)
    THEN RAISE(ABORT, 'Reservation already has completed work') END;
    SELECT CASE WHEN NEW.is_cancelled = 0 AND NOT EXISTS (
        SELECT 1 FROM work_shifts AS w
        WHERE w.master_id = NEW.master_id
          AND w.starts_at <= NEW.starts_at AND w.ends_at >= NEW.ends_at
    ) THEN RAISE(ABORT, 'Appointment is outside the work schedule') END;
    SELECT CASE WHEN NEW.is_cancelled = 0 AND (OLD.is_cancelled = 1 OR NEW.service_id <> OLD.service_id OR NEW.starts_at <> OLD.starts_at OR NEW.ends_at <> OLD.ends_at)
        AND (unixepoch(NEW.ends_at) - unixepoch(NEW.starts_at)) <> 60 * (
            SELECT duration_minutes FROM services WHERE id = NEW.service_id
        )
    THEN RAISE(ABORT, 'Appointment duration differs from service duration') END;
    SELECT CASE WHEN NEW.is_cancelled = 0 AND EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.master_id = NEW.master_id AND a.is_cancelled = 0 AND a.id <> OLD.id
          AND a.starts_at < NEW.ends_at AND a.ends_at > NEW.starts_at
    ) THEN RAISE(ABORT, 'Appointment overlaps an existing reservation') END;
END;

CREATE TRIGGER completed_work_insert_guard
BEFORE INSERT ON completed_works
BEGIN
    SELECT CASE WHEN NOT EXISTS (
        SELECT 1 FROM masters AS m
        WHERE m.id = NEW.master_id AND m.hired_on <= date(NEW.performed_at)
          AND (m.dismissed_on IS NULL OR date(NEW.performed_at) <= m.dismissed_on)
    ) THEN RAISE(ABORT, 'Completed work is outside employment dates') END;
    SELECT CASE WHEN NEW.appointment_id IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.id = NEW.appointment_id AND a.master_id = NEW.master_id
          AND a.service_id = NEW.service_id AND a.is_cancelled = 0
    ) THEN RAISE(ABORT, 'Completed work does not match the reservation') END;
END;

CREATE TRIGGER completed_work_update_guard
BEFORE UPDATE ON completed_works
BEGIN
    SELECT CASE WHEN NOT EXISTS (
        SELECT 1 FROM masters AS m
        WHERE m.id = NEW.master_id AND m.hired_on <= date(NEW.performed_at)
          AND (m.dismissed_on IS NULL OR date(NEW.performed_at) <= m.dismissed_on)
    ) THEN RAISE(ABORT, 'Completed work is outside employment dates') END;
    SELECT CASE WHEN NEW.appointment_id IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM appointments AS a
        WHERE a.id = NEW.appointment_id AND a.master_id = NEW.master_id
          AND a.service_id = NEW.service_id AND a.is_cancelled = 0
    ) THEN RAISE(ABORT, 'Completed work does not match the reservation') END;
END;

-- Salary and statistics can be obtained by grouping or filtering this view by
-- master, service and any period. The old price and percentage stay unchanged.
CREATE VIEW completed_work_report AS
SELECT c.id AS work_id, c.master_id,
       trim(m.last_name || ' ' || m.first_name || ' ' || m.patronymic) AS full_name,
       m.last_name, m.first_name, m.patronymic,
       date(c.performed_at) AS work_date, c.performed_at,
       s.name AS service_name, c.price_kopecks, c.commission_percent,
       CAST(round(c.price_kopecks * c.commission_percent / 100.0) AS INTEGER) AS salary_kopecks
FROM completed_works AS c
JOIN masters AS m ON m.id = c.master_id
JOIN services AS s ON s.id = c.service_id;

-- Fictional test data.
INSERT INTO masters (id, last_name, first_name, patronymic, hired_on, dismissed_on, commission_percent)
VALUES
    (1, 'Иванов', 'Алексей', 'Сергеевич', '2024-01-15', NULL, 40),
    (2, 'Петров', 'Дмитрий', 'Олегович', '2024-03-01', NULL, 35),
    (3, 'Сидорова', 'Мария', 'Андреевна', '2024-06-10', NULL, 45),
    (4, 'Кузнецов', 'Андрей', 'Викторович', '2024-02-20', '2025-10-31', 30);

INSERT INTO services (id, name, duration_minutes, price_kopecks)
VALUES
    (1, 'Замена масла', 45, 150000),
    (2, 'Диагностика', 30, 120000),
    (3, 'Замена тормозных колодок', 60, 250000),
    (4, 'Шиномонтаж', 60, 180000),
    (5, 'Развал-схождение', 45, 200000);

INSERT INTO master_services (master_id, service_id)
VALUES (1, 1), (1, 2), (1, 3), (2, 1), (2, 3), (2, 4),
       (3, 2), (3, 4), (3, 5), (4, 1), (4, 2);

INSERT INTO work_shifts (master_id, starts_at, ends_at)
VALUES (4, '2025-10-15 08:00', '2025-10-15 16:00'),
       (1, '2025-11-10 09:00', '2025-11-10 18:00');

-- Create several weeks of individual shifts from the current date.
WITH RECURSIVE days(day, n) AS (
    SELECT date('now', 'localtime'), 0
    UNION ALL
    SELECT date(day, '+1 day'), n + 1 FROM days WHERE n < 41
)
INSERT INTO work_shifts (master_id, starts_at, ends_at)
SELECT 1, day || ' 09:00', day || ' 18:00'
FROM days WHERE strftime('%w', day) NOT IN ('0', '6')
UNION ALL
SELECT 2, day || ' 11:00', day || ' 20:00'
FROM days WHERE strftime('%w', day) NOT IN ('1', '2')
UNION ALL
SELECT 3, day || ' 10:00', day || ' 16:00'
FROM days WHERE strftime('%w', day) IN ('1', '2', '4', '6');

INSERT INTO appointments (id, master_id, service_id, starts_at, ends_at, customer_name)
VALUES
    (1, 4, 2, '2025-10-15 10:00', '2025-10-15 10:30', 'Демо-клиент 1'),
    (2, 1, 1, '2025-11-10 09:00', '2025-11-10 09:45', 'Демо-клиент 2');

-- A future reservation and a cancelled one let the booking form demonstrate availability.
INSERT INTO appointments (master_id, service_id, starts_at, ends_at, customer_name)
SELECT 1, 1, strftime('%Y-%m-%d %H:%M', starts_at, '+60 minutes'),
       strftime('%Y-%m-%d %H:%M', starts_at, '+105 minutes'), 'Демо-клиент 3'
FROM work_shifts
WHERE master_id = 1 AND date(starts_at) > date('now', 'localtime')
ORDER BY starts_at LIMIT 1;

INSERT INTO appointments (master_id, service_id, starts_at, ends_at, customer_name, is_cancelled)
SELECT 1, 2, strftime('%Y-%m-%d %H:%M', starts_at, '+120 minutes'),
       strftime('%Y-%m-%d %H:%M', starts_at, '+150 minutes'), 'Демо-клиент 4', 1
FROM work_shifts
WHERE master_id = 1 AND date(starts_at) > date('now', 'localtime')
ORDER BY starts_at LIMIT 1;

INSERT INTO appointments (master_id, service_id, starts_at, ends_at, customer_name)
SELECT 2, 3, strftime('%Y-%m-%d %H:%M', starts_at, '+60 minutes'),
       strftime('%Y-%m-%d %H:%M', starts_at, '+120 minutes'), 'Демо-клиент 5'
FROM work_shifts
WHERE master_id = 2 AND date(starts_at) > date('now', 'localtime')
ORDER BY starts_at LIMIT 1;

INSERT INTO completed_works (master_id, service_id, appointment_id, performed_at, price_kopecks, commission_percent)
VALUES
    (4, 2, 1, '2025-10-15 10:30', 100000, 30),
    (4, 1, NULL, '2025-10-15 12:00', 135000, 30),
    (1, 1, 2, '2025-11-10 09:45', 150000, 40),
    (1, 3, NULL, '2025-11-10 15:00', 250000, 40),
    (1, 2, NULL, '2025-11-11 11:00', 120000, 40),
    (2, 4, NULL, '2025-11-11 12:30', 180000, 35),
    (2, 1, NULL, '2025-11-12 14:15', 150000, 35),
    (3, 2, NULL, '2025-11-12 10:30', 120000, 45),
    (3, 5, NULL, '2025-11-12 15:00', 200000, 45),
    (3, 4, NULL, '2025-11-13 11:00', 180000, 45);

COMMIT;
