PRAGMA foreign_keys = 1;

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    emailaddress VARCHAR UNIQUE NOT NULL,
    password VARCHAR NOT NULL,
    isadmin BOOLEAN DEFAULT FALSE);

CREATE TABLE zones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    zone VARCHAR NOT NULL,
    owner INTEGER NOT NULL,
    UNIQUE(zone),
    FOREIGN KEY(owner) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE );

-- settings made in the web interface (JSON values), e.g. the RIPE organisation handles
CREATE TABLE settings (
    name VARCHAR PRIMARY KEY,
    value TEXT NOT NULL);
