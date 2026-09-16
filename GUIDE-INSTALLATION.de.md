# LinkBay: Installations- und Benutzerhandbuch

Vielen Dank, dass Sie sich für **LinkBay** entschieden haben, den eBay-Konnektor für PrestaShop.
Dieses Handbuch begleitet Sie von der Installation bis zur Synchronisierung von Bestand und Preisen.

---

## 1. Übersicht

LinkBay **importiert Ihre eBay-Angebote** in PrestaShop und **synchronisiert den Bestand** in beide Richtungen, kontinuierlich über den eingebauten Cron. Es verwaltet außerdem Ihre **eBay-Bestellungen** (Kunde, Adresse, Produkte), **Varianten**, **Steuern**, **mehrere Marktplätze**, einen **Bestandspuffer** und **dynamische Preise**.

> **Kein eBay-Entwicklerkonto erforderlich.** Die eBay-Anwendung und der Aktivierungsdienst werden von Beassisted bereitgestellt: Klicken Sie einfach auf **„Mit eBay verbinden“** und autorisieren Sie Ihr Verkäuferkonto.

---

## 2. Voraussetzungen

| Element | Voraussetzung |
|---|---|
| PrestaShop | 1.7.8 oder höher |
| PHP | 7.4 oder höher |
| eBay | Ein aktives **Verkäuferkonto** |

---

## 3. Installation

1. Im Backoffice: **Module → Modulverwaltung**.
2. Klicken Sie auf **„Modul hinzufügen“** und laden Sie `linkbay.zip` hoch.
3. Klicken Sie auf **„Installieren“**. Das Modul legt seine eigenen Tabellen und sein Menü **LinkBay** an (keine PrestaShop-Tabelle wird geändert).

---

## 4. Mit eBay verbinden

1. Gehen Sie zu **LinkBay → Konfiguration**.
2. Klicken Sie auf **„Mit eBay verbinden“**.
3. Melden Sie sich bei Ihrem eBay-**Verkäuferkonto** an und **autorisieren** Sie die Anwendung.
4. Der Shop ruft seine Zugriffstoken automatisch ab: Es ist kein Code einzugeben.

> ⚠️ **Wartungsmodus**: Deaktivieren Sie den Wartungsmodus während der Verbindung (**Shop-Parameter → Allgemein → Wartung → „Shop aktivieren“**). eBay leitet den Browser auf eine Shop-URL zurück, die die Wartungsseite blockiert.

> 💬 Brauchen Sie Hilfe? **contact@beassistnow.com**

---

## 5. Empfohlene Einstellungen

In **LinkBay → Konfiguration**:

- **eBay-Benutzername**: Ihr Verkäufername (z. B. `bridgefurb`). Er wird automatisch aus Ihrer ersten eBay-Bestellung erkannt.
- **eBay-Marktplätze**: Wählen Sie die eBay-Seiten aus, auf denen Sie verkaufen (Frankreich, Deutschland, Großbritannien…).
- **Steuerregel für importierte Produkte**: Wählen Sie die PrestaShop-Regel, die **auf importierte Produkte** angewendet wird. eBay enthält die MwSt.; das Modul rechnet in den Nettopreis um.
  - ⚠️ Wenn Sie ein **Drittanbieter-MwSt.-Modul** verwenden, wählen Sie **„Keine Steuerregel“**, um Konflikte zu vermeiden.
- **Standard-PrestaShop-Kategorie**: die Zielkategorie.
- **Bestandspuffer**: Halten Sie eine Sicherheitsmarge (z. B. 80 % des echten Bestands senden).
- **Wettbewerbsfähige Preisregeln (dynamische Preisgestaltung)**: Erstellen Sie Ihre Regeln (z. B. „wenn Bestand > 50, Preis um 5 % senken; wenn Bestand < 5, um 10 % erhöhen“).
- **Demo-Modus**: standardmäßig deaktiviert. Aktivieren Sie ihn, um das Modul mit einem simulierten Katalog ohne eBay-Konto zu testen.

---

## 6. Verwendung

### Automatischer Import
Der **eingebaute Cron** importiert Ihre aktiven Angebote und synchronisiert den Bestand. Die Häufigkeit ist einstellbar (Standard 15 Min.) und ein Server-Cron ist nicht nötig. Der erste Import kann je nach Anzahl der Produkte mehrere Minuten dauern (über 2 Stunden bei manchen Shops mit mehr als 500 Produkten).

### Manueller Import
**LinkBay → Import**: Die eBay-Kategorien über das **Dropdown** durchsuchen, Angebote ankreuzen, dann **„Auswahl importieren“**.

### eBay-Bestellungen
Das Modul erstellt Ihre eBay-Bestellungen in PrestaShop neu (Kunde, Adresse, Produkte), markiert sie als bezahlt und aktualisiert den Bestand automatisch.

### Übersicht
**LinkBay → Übersicht**: Eine Checkliste der zu behebenden Probleme, mit **„Automatisch reparieren“** (z. B. veraltete Kombinationen, Importfehler, fehlende Bilder). Ein Klick genügt.

---

## 7. Kompatibilität mit Ihren anderen Modulen

- LinkBay verwaltet **nur die eBay zugeordneten Produkte**. Es ändert nie Produkte, die Sie anderswo verwalten.
- Es ändert nie die **globalen Steuereinstellungen** des Shops.
- Die Karte **„Kompatibilität & Konflikte“** listet aktive Module auf, die ebenfalls auf Produktänderungen reagieren.
- **MwSt.**: Wenn ein Drittanbieter-Modul die MwSt. verwaltet, wählen Sie **„Keine Steuerregel“** in LinkBay: Das Modul arbeitet weiter, ohne Konflikt.

---

## 8. Fehlerbehebung

| Problem | Lösung |
|---|---|
| „invalid_grant“ nach Rückkehr von eBay | Die Verbindung war bereits erfolgreich (doppelter Callback-Aufruf). Backoffice neu laden. |
| Angebote nicht gefunden | Prüfen Sie Ihren **eBay-Benutzernamen** und die gewählten **Marktplätze**. |
| Preise unverändert | Stellen Sie sicher, dass eine Preisregel zum aktuellen Bestand passt. |
| Verbindung verloren | Klicken Sie erneut auf **„Mit eBay verbinden“** in der Konfiguration. |

---

## 9. Support

📧 **contact@beassistnow.com**: Beassisted steht Ihnen für Einrichtung und Fragen zur Verfügung.

---

*LinkBay · © Beassisted*
