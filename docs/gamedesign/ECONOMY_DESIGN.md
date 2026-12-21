# 💹 GalaxyQuest — Wirtschaftssystem Design Document

**Version:** 2.0  
**Status:** Implementiert (Phase E1) — aktiv in Entwicklung  
**Letztes Update:** 2026-04-01  
**Inspirationsquellen:** Victoria 3 (Paradox, 2022) · X4: Foundations (Egosoft, 2018) · Anno 1800 (Blue Byte, 2019)

---

## Implementierter On-Demand-Pfad

Der PHP-Server ist ueber den On-Demand-Ledger (`OnDemandEconomy`,
`ColonyEconomySimulation`, `ResourceLedger`) die einzige Wirtschaftsautoritaet.
Es gibt kein Feature-Flag und keinen Legacy-Pfad mehr. Vor dem Deployment
`php scripts/migrate.php up` und `php scripts/migrate.php verify` ausfuehren;
ohne die On-Demand-Migrationen schlagen Wirtschaftsanfragen explizit fehl.

- Kolonien rechnen nur bei Zugriff nach: persistenter Cursor, feste 300-Sekunden-Schritte,
  maximal ein Spieltag je Request. `pending_seconds` zeigt verbleibende Offline-Zeit;
  weitere Snapshot-Requests arbeiten diese ab. Mutationen mit Rueckstand liefern HTTP 409.
  Wiederholtes Lesen bei gleichem Cursor produziert weder Ressourcen noch Zufriedenheit.
- Primaerrohstoffe und 18 industrielle Rezepte verwenden denselben Bestand. Verarbeitung
  verbraucht tatsaechliche Vorprodukte, Arbeitskraft und Energie; Nahrung aus dem Lager
  hat Vorrang. Volle Lager stoppen Produktion, ohne endliche Vorkommen zu vernichten.
- Fuenf Bevoelkerungsklassen konsumieren eigene Warenkoerbe. Wachstum wird mit Bruchteilen
  fortgeschrieben; Versorgung, Beschaeftigung und Dienstleistungen steuern Zufriedenheit.
  Zehn versorgte Stunden erlauben Aufstieg, fuenf Mangelstunden Abstieg. Die
  Ueberlebensuntergrenze ist eine Person. Figuren im Renderer sind ausschliesslich Darstellung.
- Gebaeudelevel sind wirtschaftlich wirksam; Oberflaechen-Slots und klassische Bauauftraege
  teilen eine kostenpflichtige Queue. Level 0 bezeichnet noch nicht fertiggestellte Slots.
  Auftraege wechseln die Produktionsrate erst am Fertigstellungszeitpunkt.
  Bereits vorhandene Slotlevel werden beim ersten Zugriff mit Aggregatleveln abgeglichen.
- Einkommensteuer erzeugt Credits aus Klasseneinkommen. Produktionssteuer fuehrt einen
  Teil des Outputs zum festen Basiswert an die Staatskasse ab; Handelssteuer wirkt beim
  Kauf/Verkauf. Produktionsmethoden, bestehende Subventionsboni und Wirtschaftspolitik
  wirken erst nach Abrechnung mit den bisherigen Einstellungen.
- Marktorders, Bau, Forschung und Werft sowie Ressourcen-/Schiffsreservierung fuer
  Frachter verwenden transaktionale Abbuchung. Handelsrouten benoetigen vorhandene
  `large_cargo`-Schiffe mit ausreichender Kapazitaet; sie erzeugen keine Gratisfrachter.
  Lieferungen werden vor Gutschrift abgerechnet; Ueberlaeufe bleiben erhalten, statt
  Fracht still zu vernichten. Ankuenfte werden in begrenzten, exklusiv gesperrten Batches verarbeitet.

### Abnahmegrenze: endliche autonome Wirtschaft

Ein reproduzierbarer In-memory-Test mit zwei gebundenen NPC-Kolonien, einer
menschlichen Kolonie und einem finanzierten Haendler durchlaeuft sieben Tage
in 169 stuendlichen Fenstern. Aus einmalig gesetzten Bestaenden entstehen
147 NPC-Auftraege und 87 abgeschlossene, bezahlte Routen: 2.529 Metall und
48 Stahllegierung. Einkommen- und Produktionssteuer sind im Szenario null;
die Summe aus Konten, Haendlerkapital und Order-/Routen-Escrow bleibt 500.000
Credits. Das ist keine allgemeine Ueberlebens- oder Gewinnzusage: Es gab 293
Rueckstellungsgruende und in diesem Szenario keine Methodenwechsel oder Bauten.
Eine separate, endlich finanzierte Variante prueft einen tatsaechlichen Bau
und dessen Abschluss beim Offline-Aufholen.

Ein freiwilliges menschliches Verkaufsangebot veraendert in einer identischen
Vergleichsvariante die naechste Metalllieferung von 208 auf 1 Einheit; ohne
Antwort bleiben menschliche Konten und Lager unveraendert. Die 300-Sekunden-
Abrechnung prueft tatsaechliche Produktion und Verbrauch; volles Lager stoppt
Abbau statt unendlich Vorrat zu erzeugen. Das ist keine vollstaendige
Massenbilanz ueber alle Rezepte und alle sieben Tage. Eine vier Tage verpasste
Zeit wird begrenzt aufgeholt, Entscheidungen werden nicht nachgespielt und
verspaetete Fracht wirkt nicht rueckwirkend auf die Produktion.
Keine automatische Weltbereitstellung, periodische Produktionsabrechnung oder
Deployment folgt aus diesem Test.

### Kolonie bis Galaxie

`GET api/colony_economy.php?action=snapshot&colony_id=N` liefert `colony`, `economy`,
`buildings`, `slots`, `pop_classes`, `catalog` und `layout`. Die ersten Zugriffe legen
eine neue Ausgangsbasis an; historische Ertraege vor Aktivierung werden nicht nachgerechnet.
Fehlende Credit-Spalten werden mit 1.000 Startcredits angelegt; vorhandene Guthaben
bleiben unveraendert. Tier 2/3/4/5 benoetigt jeweils `energy_tech`, `computer_tech`,
`quantum_computing` bzw. `dark_energy_tap`; Premium-Methoden benoetigen Quantenforschung.

`GET api/colony_economy.php?action=macro[&galaxy=N&system=N]` aggregiert ausschliesslich
bereits abgerechnete Marktprojektionen. `represented_colonies`, `oldest_settled_at` und
`newest_settled_at` legen Abdeckung und Alter offen. Nicht besuchte Kolonien werden dabei
**nicht** simuliert. Angebot ist Lagerbestand/24 plus stuendlicher Output, Nachfrage
der Warenbedarf pro Stunde (auch ungedeckte industrielle Nachfrage). Preise verwenden
`Basispreis * clamp((Nachfrage/Angebot)^0.4, 0.3, 3.5)`. Es gibt keinen neuen
Wirtschaftsdaemon und keinen weltweiten Produktionsscan.

Authentifizierte POST-Aktionen `build`, `buy`, `sell` und `set_method` verlangen CSRF.
Bestehende Bau-, Kolonie-, Markt- und Wirtschafts-APIs delegieren bei aktiver Flag auf
denselben Pfad. Der galaktische Sofortmarkt bleibt ein externer Market-Maker, kein
Orderbuch mit endlichem NPC-Inventar. Regionale Alt-Quotes und Legacy-Tick-Events sind nicht
Bestandteil dieser neuen Preisautoritaet. Militaerische/NPC-Weltsimulation und andere
Legacy-Ticks werden dadurch nicht zu einer vollstaendig ereignisbasierten Simulation.

### Zeitbasierte NPC-Handelslogistik

NPC-Handelsrouten verwenden denselben On-Demand-Bestand und Warenkatalog (fuenf
Primaerressourcen und alle verarbeiteten Gueter). Der Routenprozessor rechnet
die Quellkolonie vor dem Einkauf und die Zielkolonie vor einer faelligen Lieferung ab;
bei `pending_seconds >= 300` bleibt die Route unveraendert (der normale
Settlement-Cursor kann dabei weiter aufholen), statt mit veraltetem Lagerbestand
zu handeln. Planung, Einkauf und Abflug koennen in einem Tick
stattfinden. Eine bereits faellige Ankunft wird ebenfalls zugestellt und verkauft,
ohne auf kuenstliche Status-Ticks zu warten. `departure_at`/`arrival_at` bleiben
die geplanten Zeitpunkte; alte Routen ohne `arrival_at` verwenden die Ankunft der
verknuepften Flotte. Verspaetete Verarbeitung produziert keine Waren rueckwirkend
auf dem noch nicht zugestellten Transportgut. Uebersprungene Entscheidungs- und
Gelegenheitsfenster werden nicht nachgespielt.

Jede Route wird nach erneutem Lesen und Zeilensperre in einer Transaktion bzw.
Savepoint verarbeitet. OnDemand-Ledger-Mutationen halten Bestand, Settlement-Cursor
und Marktprojektion zusammen; wiederholte oder veraltete Aufrufe koennen keine
zweite Abbuchung, Lieferung, Einnahme oder Aktivflotten-Freigabe ausloesen.
Route-Flotten werden nicht vom normalen Flottenankunfts-Resolver bearbeitet.
Da NPC-Routen keine Schiffe fuehren, gilt als explizite Logistikregel eine feste
Geschwindigkeit von 100 ly/h mit vorhandenen 3-D-Systemkoordinaten und
Transitzeit-Helfer. Spezies-/Fraktions-FTL wird damit nicht simuliert; das
Koordinatenmodell kennt keine orbitalen Abstaende zwischen Koerpern desselben
Systems, fuer die die Mindestflugzeit von 30 Sekunden gilt.

### Freiwillige, finanzierte NPC-Aufträge

NPC-Handel mit menschlichen Kolonien ist standardmäßig deaktiviert. Menschen
und NPC-Gegenparteien müssen endliche Kauf-/Verkaufsaufträge ausdrücklich
erstellen; es gibt keine automatische Zustimmung oder unbegrenzte Kreditlinie.
Der bestehende Sofortmarkt bleibt davon getrennt. Die neue append-only Migration
`migrate_standing_trade_orders_v1.sql` erzeugt keine Konten, Kolonien oder Vorräte.

**NPC-Autonomie (opt-in):** `migrate_npc_economy_orders_v1.sql` und die explizite
Offline-Bindung mit `scripts\npc_economy.php bind ... --apply` aktivieren genau
eine bereits NPC-eigene Kolonie je Konto (`npc_engine`, Login aus, nicht gelöscht).
Die vollständigen Migrations-/Verbindungs-/Budget-Schritte stehen im
[Trader-Runbook](../technical/TRADERS_INTEGRATION_GUIDE.md#opt-in-autonomous-npc-colonies).
Ohne Bindung laufen keine neuen autonomen Aufträge, ohne provisionierte Welten
keine Fraktionswirtschaft; menschliche Konten bleiben ausgeschlossen.

Der vorhandene globale Stunden-Tick entscheidet je Akteur/UTC-Fenster atomar,
auch bei Force-Wiederholung nur einmal. Ausschließlich dessen gebundene Kolonie
wird on-demand abgerechnet; ein Rückstand verschiebt Orders in das nächste
Fenster. Kein periodischer Produktionsscan, keine Konten-/Planetenübernahme,
keine Waren- oder Credit-Zuschüsse. Diese Bindung ist die zivilisationsweite
Finanz- und Marktrolle des Eltern-Akteurs.

`migrate_npc_colony_agents_v1.sql` ergänzt darunter eine persistente
Kolonie-Agentengruppe pro NPC-eigener Dauer-Kolonie. Die 44
`npc_engine`-Konten bleiben damit die strategischen Eltern; die
Agentengruppen vertreten ihre einzelnen Kolonien als spezialisierte lokale
Gouverneure, Wirtschafts-, Forschungs-, Werft-, Logistik- und Sicherheitsrollen.
Jede Gruppe besitzt ihr eigenes Policy-Budget aus der aktiven
NPC-Budgetkonfiguration; lokale Bestände bleiben zusätzlich verbindlich, es wird
nicht aus dem Elternkonto erfunden oder verteilt.

Der globale Tick synchronisiert neue NPC-Kolonien idempotent und bewertet je
Fenster maximal 2.048 fällige Koloniegruppen, intern in atomaren 128er
Write-Chunks. Unverarbeitete Gruppen bleiben
persistiert und rotieren deterministisch in das nächste Fenster. Eine Gruppe
führt höchstens eine eigene Entscheidung aus: Ausbau, Forschung, Schiffbau,
Flotten-/Expansionsprüfung oder Diplomatie. Erfolgreiche Kosten werden vor dem
Schreiben gegen das Gruppenbudget und den Kolonievorrat geprüft; `summary_json`
bewahrt den letzten Aktionsstatus, damit Force-Wiederholungen denselben
Kolonie-Akteur nicht erneut im selben Stundenfenster ausführen. Zusätzlich
schreibt `npc_colony_agent_decisions` jede Entscheidung append-only; der
WordPress-Operator kann sie nach Trace, Aktion, Eltern-Akteur und Kolonie
analysieren, ohne den historischen Nachweis beim Ändern einer Agentenrichtlinie
zu verändern.

Echte Klassenbedürfnisse und freigeschaltete Produktionsrezepte liefern den
Bruttobedarf für sechs Stunden plus zwei Sicherheitsstunden (Subsistenz: vier).
Nahrung hat Vorrang; Strategieprofile priorisieren danach Bevölkerung oder
Industrieinputs, unabhängig von Politik/Spezies. Nur Überschuss oberhalb der
Reserven wird verkauft; Kauforders reservieren vorhandene Credits innerhalb
eines expliziten Stundenlimits. Vier Create/Cancel-Operationen sind das Maximum.
Bestehende Reservierungen und Transitimporte werden berücksichtigt, nicht
doppelt bestellt. Eigene Orders werden nach 24 Fenstern konservativ über die
normale Reststornierung erneuert; Flugverpflichtungen bleiben unangetastet.
Limits stammen aus tatsächlichen Galaxie-Quotes (Buy +10%, Sell −10%).
Routen benötigen weiterhin reale Finanzierung und Reisezeit; Langstrecken,
Teilmengen und verzögerte Zustellung können trotz Reserve zu Engpässen führen.
Status/Preview-CLI und NPC-Logs zeigen Bedarf, Budget, Orders und Aufschübe.
Der finanzierte Standing-Order-Block führt keine zweite freie Bau-Schleife aus;
Ausbau und weitere lokale Ressortentscheidungen kommen ausschließlich aus dem
persistierten Kolonie-Agentenlauf. Freiwillige Spieleranfragen mit Fristen sind
im folgenden begrenzten Block umgesetzt.

Ein Kaufauftrag reserviert sofort Menge × Limitpreis aus dem Besitzerkonto;
ein Verkaufsauftrag reserviert die tatsächlichen Waren über denselben Ledger.
Mengen sind ganze Einheiten (1–1000000), Limitpreise Cent-genau (0,01–1000000
Credits), das endliche Gesamtbudget ist auf 10000000000 Credits begrenzt.
Importaufträge sind bei Autarkie nicht zulässig. GET-Preis-/Auftragslisten sind
rein lesend; Erstellen und Stornieren verlangen Authentifizierung und CSRF.

Händler verbinden finanzierte Angebote zwischen verschiedenen Systemen derselben
Galaxie. Quelle/Ziel, Ware, Restmengen, reserviertes Budget, Händlerkapital und
die virtuelle NPC-Frachtgrenze von 10000 Einheiten begrenzen jede Route.
Beim Erwerb bezahlt der NPC den Verkäufer zum Angebotspreis; Waren verlassen
die Verkaufsreservierung und gehen in die Fracht. Die zugesagte Kaufmenge und
ihr Budget werden zugleich als unveränderliche Routenverpflichtung abgetrennt.
Bei Ankunft erhält der Käufer seine Waren und der NPC das zugesagte Kaufbudget,
atomar und genau einmal. Es entstehen keine neuen Credits oder Handelssteuern.
Geldbilanz: Spielerkonten + Händlerkapital + Auftragstreuhand + Routentreuhand.
Warenbilanz: Bestand + offene Verkaufsreservierungen + Transit, abgesehen von
bestehender Produktion/Verbrauch.

Stornieren gibt ausschließlich noch nicht zugeteilte Reservierungen zurück.
Schon gestartete Lieferungen bleiben trotz Stornierung oder Politikänderung
gedeckt; „vollständig zugeteilt“ bedeutet nicht „bereits geliefert“.
Alle Besitzer werden deterministisch vor Kolonien und Routen gesperrt; auch
Handel zwischen zwei Kolonien desselben Besitzers bleibt atomar.

Unfinanzierte Legacy-Planungen ohne Fracht werden abgebrochen. Bereits erworbene,
reisende oder zugestellte Legacy-Routen werden mit erhaltenen Beständen,
Flotten und Historie quarantänisiert, ohne Spielerabbuchung oder neue NPC-Einnahme.
Manuelle, individuell belegte Betreiber-Reconciliation bleibt nötig; es wird
keine frühere Zustimmung unterstellt. Die Quarantäne belegt weiter Flottenplätze.
Die explizit gebundene NPC-Koloniewirtschaft und freiwillige Versorgungsanfragen
sind umgesetzt; umfassende Fraktionsmandate, Rufkampagnen und Beratung bleiben Entwurf.

### Freiwillige Versorgungs- und Überschussanfragen mit sicherem Standard

`EconomicRequests` ergänzt den vorhandenen Stunden-Tick um Einladungen zu einem
**wirklich finanzierten, offenen NPC-Kaufauftrag** oder einen vom NPC-Profil
aus gemessenem Überschuss reservierten Verkaufsauftrag. Eine Anfrage
reserviert **nichts** beim Menschen und verhindert keine autonome NPC-Erfüllung.
Ohne Antwort verfällt sie ohne Abbuchung, Warenentzug, Rufverlust oder Strafe.
Fristen sind persistente absolute UTC-Zeitpunkte, maximal 24 Stunden und nie
länger als die restliche Laufzeit des zugrunde liegenden NPC-Auftrags.

Die Auswahl verwendet den bestehenden Stunden-Seed: höchstens eine Anfrage pro
NPC/Stunde, eine pro NPC/Spieler in 24 Stunden und eine pro NPC-Auftrag/Spieler;
höchstens drei noch offene Anfragen pro Spieler. Nur vorhandene menschliche
Kolonien in derselben Galaxie, aber einem anderen System werden angesprochen,
wie bei den bestehenden legalen Händlerrouten. Öffentliche Antworten enthalten
keine fremden Konten, Kolonien oder verborgenen Galaxie-Koordinaten. Eine
Ingame-Nachricht und ein deduplizierter `mail_outbox`-Eintrag entstehen atomar
mit der Anfrage; Mail-Opt-out wird respektiert, Versand bleibt ein unabhängiger
Worker. Der interne Link öffnet die eigene Kolonie im Markt.

Menge (1–100 ganze Einheiten) und Centpreise sind unveränderlich. Der angezeigte
Verkaufspreis beträgt **NPC-Kauflimit minus 0,01 Credits je Einheit**; beim
Überschusskauf beträgt der maximale Kaufpreis **NPC-Verkaufslimit plus 0,01**
je Einheit. Diese feste Differenz finanziert den bestehenden Händler. Die UI und
Nachricht nennen den Preis und maximalen Gesamtbetrag. Annahme ist ein authentifizierter,
CSRF-geschützter POST. Bei `now >= expires_at` ist sie gesperrt. Unter sortierten
Besitzer-/Koloniesperren werden Eigentum, Akteur, Ware, Politik, Geografie,
Restmenge und tatsächliches NPC-Treuhandbudget erneut geprüft. Das genaue
Budget wird aus dem öffentlichen NPC-Auftrag in einen privaten endlichen
Kaufauftrag **verschoben, nicht neu finanziert**; die genaue menschliche
Warenmenge wird über `StandingOrders` in einem Verkaufsauftrag reserviert.
Umgekehrt verschiebt ein Überschusskauf ausschließlich bereits reservierte NPC-Ware
in den privaten Verkaufsauftrag und reserviert beim Spieler genau Menge ×
vereinbartes Kauflimit. Vor Annahme wird kein Spielerguthaben reserviert.
Beide Aufträge sind gegenseitig gebunden. Kein anderer Käufer/Verkäufer kann
diese Zusage verbrauchen; konkurrierende Einladungen erhalten keine überbuchte
Finanzierung. Hintergrundfüllung oder Stornierung vor Annahme führt zu
`unavailable`/HTTP 409 ohne menschliche Reservierung. Warenmangel oder Politik-
Konflikt rollt die gesamte Annahme zurück. Wiederholte Annahme liefert denselben
bestätigten Auftrag, auch nach expliziter Stornierung, ohne neue Reservierung.

Erfüllung ist **nicht sofortig** und hat keinen garantierten Liefertermin:
normale finanzierte Händler, Kapital, Flottenplätze und Reisezeit sind weiterhin
Voraussetzungen. Die NPC-24-Stunden-Auftragspflege storniert diese privaten
Zusagen nicht. Der Spieler kann seinen Auftrag ausdrücklich stornieren;
dann werden ausschließlich beide unzugeteilten Reste freigegeben. Bereits
gestartete Fracht und Routentreuhand bleiben gedeckt. Selbsthandel ist hier
kein gültiger Einladungstyp (NPC ohne Login und menschlicher Empfänger sind
verschiedene Akteure); bestehende normale Same-owner-Aufträge bleiben möglich.

Zustände: `pending → accepted | declined | expired | unavailable`. Reine,
eigentümerbezogene GETs zeigen den effektiven Ablauf ohne Schreibzugriff;
der globale Stunden-Schritt persistiert abgelaufene Zustände. Die Markt-UI
zeigt Preis, Gesamtmenge, Frist, Reservierungswarnung und bestätigten Auftrag;
alte, abgelaufene oder gerade mutierende Daten erlauben keine Aktion.
Append-only `migrate_economy_requests_v1.sql` und `migrate_economy_request_purchase_v1.sql`
samt Down-Skripten sind vor Deployment erforderlich. Das neue Down verweigert
Rückbau bei vorhandenen Kaufanfragen, deren Historie nicht verlustfrei im alten
Schema darstellbar ist. Rückbau verlangt pausierte Mutationen und verweigert
das stille Veröffentlichen noch aktiver privater Paare. Keine Migration,
NPC-Bindung, Weltprovisionierung, Mailzustellung oder Scheduler-Aktivierung
wurde für diesen Block auf der Live-Datenbank ausgeführt.

### Weltereignisse (stuendliche "Sachentscheidungen")

Der globale Tick wuerfelt einmal pro Stundenfenster (`floor(unix/3600)`, deterministisch
geseedet) Ereignisse aus `src/Economy/WorldEvents.php` und speichert sie in `world_events`
(System- oder Galaxie-Scope, optional ein Gut, `modifier_json`, `starts_at`/`ends_at`):

| Ereignis | Scope | Wirkung | Dauer | p/Fenster |
|---|---|---|---|---|
| Versorgungsschock | System, Primaergut | Produktion ×0,5–0,8, Preis ×1,15–1,4 | 6–24 h | 20 % |
| Nachfrageboom | Galaxie, Fertigware | Nachfrage ×1,1–1,35 | 12–48 h | 15 % |
| Handelsstoerung | System, alle Waren | Preis ×1,1–1,3 | 6–18 h | 15 % |
| Rohstofffund | System, Rohstoff | Produktion ×1,2–1,6, Preis ×0,75–0,9 | 12–48 h | 10 % |

Hoechstens `WORLD_EVENTS_MAX_ACTIVE` (6) Ereignisse sind gleichzeitig aktiv. Preise werden zu
`Basispreis * clamp(((Nachfrage*Nachfragefaktor)/Angebot)^0.4 * Preisfaktor, 0.3, 3.5)`;
die Klammer gilt weiterhin. Produktionsfaktoren wirken nur auf den Anteil eines 300-s-Settle-
Schritts, der sich mit dem Ereigniszeitraum ueberschneidet. Da Ereignisse erst einen Schritt
nach ihrer Erzeugung beginnen und zeitlich begrenzt sind, ist das Ergebnis unabhaengig davon,
wann eine Kolonie abgerechnet wird. Der Tick schreibt keine Kolonie-Bestaende. Aktive
Ereignisse liefern `market.php?action=get_prices` (`world_events`) und `get_active_events`;
das Marktfenster zeigt sie als "Weltereignisse". Betroffene Spieler erhalten eine
Spielnachricht und hoechstens eine Digest-E-Mail pro Stunde.

---

## Inhaltsverzeichnis

1. [Executive Summary & Design-Ziele](#1-executive-summary--design-ziele)
2. [Ressourcen-Hierarchie](#2-ressourcen-hierarchie)
3. [Produktionsketten (Supply Chains)](#3-produktionsketten-supply-chains)
4. [Galaktischer Markt & Preisbildung](#4-galaktischer-markt--preisbildung)
5. [Pop-Klassensystem & Anno-Prinzip — Endlose Progression](#5-pop-klassensystem--anno-prinzip--endlose-progression) ⬅ **NEU**
6. [Pop-Wirtschaft (Lebensstandard & Konsum)](#6-pop-wirtschaft-lebensstandard--konsum)
7. [Fraktions-Wirtschaft & NPC-Ökonomie](#7-fraktions-wirtschaft--npc-ökonomie)
8. [Handelsrouten & Logistik](#8-handelsrouten--logistik)
9. [Wirtschaftspolitik](#9-wirtschaftspolitik)
10. [Technologie-Integration](#10-technologie-integration)
11. [UI/UX-Spezifikation (Frontend)](#11-uiux-spezifikation-frontend)
12. [Backend-API & Datenbankschema](#12-backend-api--datenbankschema)
13. [Implementierungs-Roadmap](#13-implementierungs-roadmap)
14. [Balancing-Grundsätze](#14-balancing-grundsätze)
15. [Offene Design-Fragen](#15-offene-design-fragen)

---

## 1. Executive Summary & Design-Ziele

### Vision

Das GalaxyQuest-Wirtschaftssystem soll ein **lebendes, reaktives Marktökosystem** schaffen, in dem Spieler nicht nur Ressourcen schürfen, sondern komplexe Produktionsketten aufbauen, Handelsstrategien entwickeln und auf Marktpreisschwankungen reagieren.

### Kerninspirationen

| Spiel | Übernommenes Konzept |
|---|---|
| **Victoria 3** | Pop-Konsum-Bedürfnisse · Warenmarkt mit dynamischen Preisen · Produktionsmethoden · Wirtschaftspolitik-Gesetze |
| **X4: Foundations** | Modulare Stationen als Wirtschaftsknoten · Angebot/Nachfrage-Preisbildung · Waren-Transportlogistik · NPC-Händler |
| **Anno 1800** | **Pop-Klassensystem** · Aufstiegsprinzip · tierstufige Bedürfnisse · endlose Progression ohne Endgame |
| **Stellaris** | Planetare Distrikte · Pop-Jobs · Fraktions-Wirtschaft |
| **Master of Orion** | Farmer/Worker/Scientist-Allokation |

### Design-Ziele

1. **Tiefe ohne Überwältigung:** Komplexe Interdependenzen, aber intuitive Darstellung
2. **Reaktive Wirtschaft:** Preise und Nachfrage reagieren auf Spielerentscheidungen und Weltgeschehen
3. **Endlose Progression (Anno-Prinzip):** Kein Endgame — immer eine höhere Pop-Klasse zu erreichen, die komplexere Güter benötigt und mehr produziert
4. **Fraktions-Integration:** NPC-Fraktionen nehmen am Markt teil, schaffen Wettbewerb und Kooperationsmöglichkeiten
5. **Colony-Spezialisierung sinnvoll machen:** Wirtschaftliche Vorteile, die echte strategische Entscheidungen erzwingen
6. **Rückwärtskompatibilität:** Aufbauend auf bestehenden Ressourcen (metal, crystal, deuterium, rare_earth, food, dark_matter)

### Nicht-Ziele

- Kein Echtzeit-Börsensimulator (zuviel Micromanagement)
- Keine vollständige Planwirtschaft (kein Befehlssystem à la Totalwar)
- **Kein klassisches „Endgame"** — der Spieler soll nie das Gefühl haben, „fertig" zu sein

---

## 2. Ressourcen-Hierarchie

Das System erweitert die bestehenden **Primär-Ressourcen** um **Zwischenprodukte** und **Fertigwaren**.

### 2.1 Tier 1 — Primär-Ressourcen (bestehend, ✅ implementiert)

| Ressource | Symbol | Quelle | Verwendung |
|---|---|---|---|
| **Metall** | ⬡ | Metal Mine | Alles |
| **Kristall** | 💎 | Crystal Mine | Schilde, Forschung |
| **Deuterium** | 🔵 | Deuterium Synth | FTL, Reaktoren |
| **Seltene Erden** | 💜 | Rare Earth Drill | High-Tech, Module |
| **Nahrung** | 🌾 | Hydroponic Farm | Pop-Ernährung |
| **Energie** | ⚡ | Solar/Fusion | Gebäudebetrieb |
| **Dunkle Materie** | ✨ | DM Mine / Quests | Premium-Käufe |

### 2.2 Tier 2 — Zwischenprodukte (neu, 🎯 zu implementieren)

Zwischenprodukte werden in **Verarbeitungsbetrieben** aus Primär-Ressourcen hergestellt.

| Produkt | Symbol | Eingaben | Gebäude | Verwendung |
|---|---|---|---|---|
| **Stahl-Legierung** | 🔩 | 2× Metall + 1× Energie | Metallurgie-Werk | Schiffbau Tier 2+, schwere Gebäude |
| **Fokus-Kristalle** | 🔷 | 3× Kristall + 1× Seltene Erden | Kristall-Schleiferei | Waffen, Forschungsgeräte |
| **Reaktorbrennstoff** | 🔋 | 2× Deuterium + 1× Seltene Erden | Raffinerie | Reaktoren, FTL-Antriebe |
| **Biokompost** | 🌱 | 2× Nahrung + 1× Energie | Bioreaktor | Pop-Wohlstand, Agrar-Kolonie-Bonus |
| **Elektronik-Bauteile** | 💡 | 1× Kristall + 1× Seltene Erden | Elektronik-Fabrik | KI-Systeme, Stationsmodule |

### 2.3 Tier 3 — Fertigwaren (neu, 💡 mittelfristig)

Fertigwaren entstehen durch Kombination von Zwischenprodukten und verleihen Pops Lebensstandard-Boni.

| Ware | Symbol | Eingaben | Effekt |
|---|---|---|---|
| **Konsumgüter** | 🛍 | 1× Stahl-Legierung + 1× Elektronik-Bauteile | Pop-Zufriedenheit +10, Credits +2/Pop |
| **Luxusgüter** | 💎 | 1× Fokus-Kristalle + 1× Biokompost | Pop-Zufriedenheit +20, Loyalität +5% |
| **Militär-Ausrüstung** | ⚔ | 2× Stahl-Legierung + 1× Fokus-Kristalle | Truppen-Kampfwert +20%, Invasions-Erfolg +10% |
| **Forschungs-Kits** | 🔬 | 1× Fokus-Kristalle + 1× Elektronik-Bauteile | Forschungs-Output +15% auf Kolonie |
| **Kolonisierungs-Pakete** | 🏗 | 1× Stahl-Legierung + 1× Biokompost + 1× Reaktorbrennstoff | Kolonie-Wachstum +25% für 10 Ticks |

### 2.4 Tier 4 — Fortschrittsgüter ✨ (Fachleute-Klasse; Anno: Artisan/Engineer-Tier)

Tier-4-Güter werden von **Fachleute-Pops** konsumiert. Ihre Herstellung erfordert Tier-2-Zwischen­produkte und era-3/4-Forschung. Sie sind teuer, selten und treiben den wirtschaftlichen Fortschritt voran.

| Ware | Symbol | Eingaben | Klasse | Effekt |
|---|---|---|---|---|
| **Neuronale Implantate** | 🧠 | 1× Fokus-Kristalle + 1× Elektronik-Bauteile | Fachleute | Forschungs-Yield ×1.5, Gesundheit +10% |
| **Quanten-Schaltkreise** | ⚛ | 1× Elektronik-Bauteile + 1× Reaktorbrennstoff | Fachleute | KI-Module, Flotten-Kommando +15% |
| **Bio-Supplemente** | 💊 | 1× Biokompost + 0.5× Fokus-Kristalle | Fachleute | Pop-Wachstum +5%, Einheiten-Moral +10% |
| **Sternbild-Kunst** | 🎨 | 1× Luxusgüter + 1× Fokus-Kristalle | Eliten | Kulturelle Einfluss-Strahlung, Loyalität +15% |
| **Fortschrittlicher Antrieb** | 🚀 | 1× Reaktorbrennstoff + 1× Stahl-Legierung | Fachleute | FTL-Geschwindigkeit +20%, Flotten-Reichweite +15% |

### 2.5 Tier 5 — Prestigegüter 👑 (Eliten + Transzendierer; Anno: Investor/Aristokrat-Tier)

Tier-5-Güter sind die seltensten und wertvollsten Waren der Galaxie. Ihre Produktion erfordert Tier-4-Eingaben, Dunkle Materie (Tier 1, selten) und era-5-Forschung. Sie sind der wirtschaftliche Beweis einer technologisch überlegenen Zivilisation.

| Ware | Symbol | Eingaben | Klasse | Effekt |
|---|---|---|---|---|
| **Void-Kristalle** | 🌌 | 1× Quanten-Schaltkreise + 1× Fokus-Kristalle + 0.5× Dunkle Materie | Eliten | Ultimativer Rohstoff, Waffensystem-Boost |
| **Synthetisches Bewusstsein** | 🤖 | 1× Neuronale Implantate + 1× Quanten-Schaltkreise | Transzendierer | KI-Gouverneure, Forschung ×5.0 |
| **Temporale Luxuswaren** | ⏳ | 1× Sternbild-Kunst + 1× Void-Kristalle | Transzendierer | Ultimativer Prestige-Status, Credits ×4.0 |

### 2.6 Ressourcen-Lager

Jede Kolonie hat begrenzte Lagerkapazität. Überschuss wird automatisch zum galaktischen Markt angeboten.

```
Tier-2-Zwischenprodukte:   5,000 Einheiten/Typ
Tier-3-Fertigwaren:        2,000 Einheiten/Typ
Tier-4-Fortschrittsgüter:  1,000 Einheiten/Typ
Tier-5-Prestigegüter:        500 Einheiten/Typ (extrem selten!)
```

---

## 3. Produktionsketten (Supply Chains)

### 3.1 Produktionskette — Schiffbau (Beispiel)

```
Metall (Tier 1)
    └─► Stahl-Legierung (Tier 2, Metallurgie-Werk)
            └─► Schiffsrumpf → Schiff Tier 2+

Kristall (Tier 1)
Seltene Erden (Tier 1)
    └─► Fokus-Kristalle (Tier 2, Kristall-Schleiferei)
            └─► Waffensysteme

Deuterium (Tier 1)
Seltene Erden (Tier 1)
    └─► Reaktorbrennstoff (Tier 2, Raffinerie)
            └─► Antrieb
```

**Vollständige Kette für Schlachtschiff Tier 3:**
- 500 Stahl-Legierung (= 1.000 Metall + 500 Energie)
- 200 Fokus-Kristalle (= 600 Kristall + 200 Seltene Erden)
- 100 Reaktorbrennstoff (= 200 Deuterium + 100 Seltene Erden)
- Bauzeit: 24h → reduzierbar durch Industrie-Kolonie-Bonus (-10%)

### 3.2 Produktionskette — Pop-Wohlstand

```
Nahrung (Tier 1)
Energie (Tier 1)
    └─► Biokompost (Tier 2, Bioreaktor)

Metall (Tier 1)
Kristall (Tier 1)
Seltene Erden (Tier 1)
    └─► Elektronik-Bauteile (Tier 2, Elektronik-Fabrik)
    └─► Stahl-Legierung (Tier 2, Metallurgie-Werk)

Stahl-Legierung + Elektronik-Bauteile
    └─► Konsumgüter (Tier 3)
            └─► Pop-Zufriedenheit +10, Credits +2/Pop/Tick
```

### 3.3 Produktionsmethoden (Victoria 3 inspiriert)

Jedes Verarbeitungsgebäude hat **wählbare Produktionsmethoden**, die Input/Output-Verhältnisse ändern:

| Gebäude | Methode A (Standard) | Methode B (Effizient) | Methode C (Premium) |
|---|---|---|---|
| Metallurgie-Werk | 2 Metall → 1 Stahl | 3 Metall → 2 Stahl | 2 Metall + 1 RE → 2 Stahl + 0.1 seltene Legierung |
| Raffinerie | 2 Deut → 1 Brennstoff | 2 Deut + 0.5 RE → 1.5 Brennstoff | Fusion-Katalysator: 1.5 Deut → 1 Brennstoff |
| Elektronik-Fabrik | Standard | Mit Robotik: +20% Output, +10% Energie-Kosten | Quantenelektronik: +50% Output, braucht Forschung lvl 8 |

---

## 4. Galaktischer Markt & Preisbildung

### 4.1 Markt-Mechanismus (X4 + Victoria 3 Hybrid)

Der **Galaktische Markt** (GalacticExchange) aggregiert Angebot und Nachfrage über alle Spieler und NPC-Fraktionen in einem Sternensystem-Cluster.

#### Preisbildung (dynamisch)

```
Preis(t) = Basispreis × Preismultiplikator(Angebot, Nachfrage)

Preismultiplikator = clamp(
    (Nachfrage / max(1, Angebot))^0.4,
    minMulti, maxMulti
)

Standardwerte:
  minMulti = 0.30  (−70% unter Basis)
  maxMulti = 3.50  (250% über Basis)
```

#### Basis-Preistabelle

| Ressource | Basispreis (Credits) | Min-Preis | Max-Preis |
|---|---|---|---|
| Metall | 10 | 3 | 35 |
| Kristall | 15 | 5 | 52 |
| Deuterium | 20 | 6 | 70 |
| Seltene Erden | 50 | 15 | 175 |
| Nahrung | 8 | 2 | 28 |
| Stahl-Legierung | 35 | 12 | 122 |
| Fokus-Kristalle | 60 | 20 | 210 |
| Reaktorbrennstoff | 55 | 18 | 192 |
| Konsumgüter | 80 | 25 | 280 |
| Luxusgüter | 200 | 60 | 700 |
| Militär-Ausrüstung | 150 | 45 | 525 |

### 4.2 Marktstrukturen

#### Lokaler Markt (Sternensystem)
- Jedes besiedelte Sternensystem hat einen **lokalen Markt**
- Radius: alle Kolonien im selben Sternensystem teilen denselben Markt
- Transportkosten: keine (inner-system)
- Aktualisierung: alle 15 Minuten (Echtzeit)

#### Regionaler Markt (Galaxie-Sektor)
- Aggregiert 3–5 benachbarte Sternensysteme (< 20 Lichtjahre)
- Transportkosten: +5% Preis pro 5 Lichtjahre Entfernung
- Aktualisierung: stündlich

#### Galaktischer Markt (Helion-Konföderation)
- Ein universeller Handelsplatz, über den jede Ressource kaufbar/verkaufbar ist
- Lieferzeit: Simulierter Transport (2–48h je nach Entfernung) → sofort kaufbar mit Aufpreis (+20%)
- Setzt Preis-Floor und Preis-Ceiling weltweit
- Zugang: Erfordert Handelsabkommen mit der Helion-Konföderation

### 4.3 Markteinschränkungen

- **Embargo:** Kriegsfraktionen können keine Waren an den Spieler verkaufen/kaufen
- **Monopol:** Wenn eine Fraktion >60% des Angebots einer Ware kontrolliert, kann sie den Preis manipulieren
- **Black Market:** Piraten-Fraktionen (Khar'Morr) bieten verbotene Güter zu +50% Preis an, ohne Fraktion

### 4.4 Markt-Events (Victoria 3 inspiriert)

> Umgesetzt ist derzeit der kleinere Katalog unter "Weltereignisse" oben; die folgende
> Tabelle bleibt Designziel.

Regelmäßige Ereignisse beeinflussen die Preise:

| Event | Effekt | Dauer |
|---|---|---|
| **Seuche** | Nahrung-Nachfrage ×2, Biokompost ×1.5 | 24–72h |
| **Piraterie-Welle** | Transport-Kosten +30%, unsichere Routen | 12–24h |
| **Technologiedurchbruch** | Bestimmte Fertigwaren -20% Kosten | 48h |
| **Ressourcen-Knappheit** | Zufällige Ressource: Angebot -50% | 6–48h |
| **Handels-Boom** | Credits +15%, alle Handelsvolumina ×1.3 | 12–24h |
| **Galaktischer Krieg** | Militär-Ausrüstung-Nachfrage ×3 | bis Kriegsende |

---

## 5. Pop-Klassensystem & Anno-Prinzip — Endlose Progression

> **Kerngedanke:** GalaxyQuest ist ein Endlosspiel ohne Endgame. Das Pop-Klassensystem nach Anno-Vorbild sorgt dafür, dass der Spieler immer ein neues Ziel vor sich hat: die nächsthöhere Pop-Klasse zu erreichen, die komplexere Güter benötigt, aber erheblich produktiver ist.

### 5.1 Die fünf Pop-Klassen

Inspiriert von Anno 1800 (Farmers → Workers → Artisans → Engineers → Investors), angepasst an das Science-Fiction-Setting von GalaxyQuest:

| Klasse | Analogie Anno | Bedürfnisse | Produktivitäts-Bonus | Max. Anteil |
|---|---|---|---|---|
| 🏕 **Kolonisten** | Farmer | Nahrung + Konsumgüter (Tier 3) | 1× Basis | 100% |
| 🏙 **Bürger** | Workers | Konsumgüter + Biokompost + Luxusgüter | 1.3× Produktion, 1.2× Credits | 80% |
| 🔬 **Fachleute** | Artisans | Luxusgüter + Neuronale Implantate + Bio-Supplemente | 1.6× Produktion, 1.5× Forschung, 1.8× Credits | 50% |
| 👑 **Eliten** | Engineers | Luxusgüter + Sternbild-Kunst + Quanten-Schaltkreise | 1.8× Produktion, 2.0× Forschung, 2.5× Credits | 20% |
| ✨ **Transzendierer** | Investors | Sternbild-Kunst + Void-Kristalle + Synthetisches Bewusstsein | 2.0× Produktion, **5.0× Forschung**, 4.0× Credits | 5% |

### 5.2 Aufstiegsmechanik (Anno-Prinzip)

**Aufstieg** (Pop steigt eine Klasse höher):
1. Alle Bedürfnisse der aktuellen Klasse für **10 aufeinanderfolgende Ticks** ≥ 99% erfüllt  
2. Die nächste Klasse ist noch **unter ihrer Maximalquote**  
3. → Exakt **1 Pop-Einheit** steigt auf (bewusstes Drosselventil, verhindert Sprunganstieg)

**Abstieg** (Pop fällt zurück):
1. Mindestens ein Bedürfnis für **5 aufeinanderfolgende Ticks** < 50% erfüllt  
2. → Exakt 1 Pop-Einheit fällt zurück (zur Stabilität)

```
satisfactionTicks[cls]++ bei jeder Runde alle Bedürfnisse ≥ 99%
→ wenn satisfactionTicks >= 10: pop fördert aufstieg
shortageTicks[cls]++   bei jeder Runde mind. 1 Bedürfnis < 50%
→ wenn shortageTicks >= 5: pop steigt ab
```

### 5.3 Endlosigkeits-Schleife

Die Schleife, die das Spiel endlos macht:

```
Höhere Pop-Klasse
    → mehr Produktivität (Credits, Forschung)
    → kann komplexere Gebäude/Flotten finanzieren
    → erschließt neue Forschung
    → schaltet Tier-4/5-Gebäude frei
        → produziert Tier-4/5-Güter
            → erfüllt Bedürfnisse höherer Klassen
                → noch mehr Transzendierer
                    → noch mehr Forschung & Credits
                        → [repeat endlos]
```

> Es gibt kein „fertig" — nur einen nächsten Meilenstein: 1% Transzendierer → 3% → 5% → und wenn das erreicht ist, beginnt die Expansion in neue Galaxie-Cluster.

### 5.4 Verbrauchsraten pro Klasse pro Pop pro Tick

| Klasse | Gut | Rate/Pop/Tick | Quelle |
|---|---|---|---|
| Kolonisten | Nahrung | 1.00 | Primär-Lager |
| Kolonisten | Konsumgüter | 0.10 | GoodStock |
| Bürger | Konsumgüter | 0.20 | GoodStock |
| Bürger | Biokompost | 0.05 | GoodStock |
| Bürger | Luxusgüter | 0.05 | GoodStock |
| Fachleute | Luxusgüter | 0.10 | GoodStock |
| Fachleute | Neuronale Implantate | 0.05 | GoodStock |
| Fachleute | Bio-Supplemente | 0.04 | GoodStock |
| Fachleute | Forschungs-Kits | 0.02 | GoodStock |
| Eliten | Luxusgüter | 0.05 | GoodStock |
| Eliten | Sternbild-Kunst | 0.04 | GoodStock |
| Eliten | Quanten-Schaltkreise | 0.02 | GoodStock |
| Eliten | Neuronale Implantate | 0.02 | GoodStock |
| Transzendierer | Sternbild-Kunst | 0.03 | GoodStock |
| Transzendierer | Void-Kristalle | 0.02 | GoodStock |
| Transzendierer | Synthetisches Bewusstsein | 0.01 | GoodStock |
| Transzendierer | Temporale Luxuswaren | 0.01 | GoodStock |

### 5.5 Happiness-Effekte pro Klasse

| Klasse | Alle Bedürfnisse erfüllt | Kritische Lücke |
|---|---|---|
| Kolonisten | +5 Happiness | −15 Happiness |
| Bürger | +10 Happiness | −10 Happiness |
| Fachleute | +15 Happiness | −5 Happiness |
| Eliten | +20 Happiness | −3 Happiness |
| Transzendierer | +25 Happiness | −1 Happiness |

> **Design-Note:** Höhere Klassen haben kleinere Strafen, weil sie „Puffer" haben (Ersparnisse, Netzwerke). Aber die Bedürfnisse sind so komplex, dass Mangel trotzdem eine Herausforderung darstellt.

---

## 6. Pop-Wirtschaft (Lebensstandard & Konsum)

### 5.1 Pop-Bedürfnispyramide (Victoria 3 inspiriert)

Jede Pop-Einheit hat **Bedürfnisse** in drei Kategorien:

```
Tier 3 – Luxus-Bedürfnisse:      Luxusgüter       → Zufriedenheit +20, Loyalität +5%
Tier 2 – Komfort-Bedürfnisse:    Konsumgüter       → Zufriedenheit +10, Credits +2/Pop
Tier 1 – Basis-Bedürfnisse:      Nahrung + Energie → Überleben (existiert bereits ✅)
```

#### Konsum-Mechanik

Jede Pop-Einheit konsumiert pro Tick:
- **Nahrung:** 1.0 Einheit (bestehend ✅)
- **Konsumgüter:** 0.2 Einheiten (neu — wenn verfügbar)
- **Luxusgüter:** 0.05 Einheiten (neu — wenn verfügbar)

Bei fehlendem Konsum:
- Keine Konsumgüter → Zufriedenheit −10, Credits-Produktion −20%
- Keine Luxusgüter → kein Zufriedenheits-Bonus (kein Malus)

### 5.2 Pop-Job-Erweiterung

Die bestehenden Pop-Jobs ([ColonySimulation.js](../../js/engine/game/ColonySimulation.js)) werden um wirtschaftliche Rollen erweitert:

| Job (neu) | Ausgabe | Benötigt Gebäude |
|---|---|---|
| **HÄNDLER** (Trader) | Credits +5, Markt-Zugang ×1.1 | Raumhafen (Spaceport) |
| **TECHNIKER** (Engineer) | Produktionsmethode-Effizienz +5%, Produktion +2 | Fabrik Level 3+ |
| **DIPLOMAT** | Fraktions-Beziehung +1/Tick, Handelsabkommen-Kosten −10% | Diplomatisches Zentrum |

### 5.3 Bevölkerungswachstum & Wirtschaft

Das bestehende Wachstumsmodell aus `ColonySimulation.js` (logistisch, nahrungsabhängig) wird mit wirtschaftlichen Modifikatoren erweitert:

```
Wachstumsmodifikator = 1.0
  + (Zufriedenheit - 50) / 100 × 0.3    // ±15%
  + (Konsumgüter-Versorgungsgrad) × 0.2  // bis +20%
  - (Arbeitslosigkeit / Gesamtpops) × 0.5 // bis -50%
```

---

## 6. Fraktions-Wirtschaft & NPC-Ökonomie

### 6.1 Fraktions-Wirtschaftsprofile

Jede NPC-Fraktion hat ein wirtschaftliches Spezialprofil:

| Fraktion | Wirtschafts-Typ | Exportiert | Importiert | Besonderheit |
|---|---|---|---|---|
| **Helion-Konföderation** | Freier Markt | Konsumgüter, Elektronik | Seltene Erden, Deuterium | Marktpreise stabilisieren |
| **Eisenflotte** | Kriegswirtschaft | Militär-Ausrüstung, Stahl | Nahrung, Konsumgüter | Blockiert Handelsrouten im Krieg |
| **Vor'Tak-Konvergenz** | Militär-Industrie | Militär-Ausrüstung, Stahl | Nahrung, Luxusgüter | Militärtechnologie +15% |
| **Omniscienta-KI** | Effiziente Planwirtschaft | Elektronik, Forschungs-Kits | Metall, Energie | Keine Verhandlung, Fixpreise |
| **Myr'Keth-Schwärme** | Extraktiv | Metall, Seltene Erden | Nahrung, Konsumgüter | Massiver Ressourcen-Output |
| **Aethernox-Wächter** | Post-Knappheit | Graviton-Relikte | Nichts (self-sufficient) | Exklusive Relikt-Technologien |
| **Khar'Morr-Piraten** | Schwarzmarkt | Militär-Ausrüstung, Luxus | Deuterium, Elektronik | −50% Preis, kein Ansehen-Verlust |

### 6.2 NPC-Handelskorporationen (X4 inspiriert)

Analog zu X4-Händlern gibt es **NPC-Handelsschiffe** die autonom zwischen Märkten navigieren:

- **Helion-Handelsflotten:** 5–15 Schiffe pro Sektor, kaufen günstig/verkaufen teuer
- **Fraktionsversorgung:** Fraktionen bauen eigene Wirtschaft auf, brauchen Ressourcen
- **Konvoi-Angriffe:** Spieler können feindliche Konvois abfangen (Piraterie-Option)

### 6.3 Wirtschaftliche Fraktions-Beziehungen

Die Fraktions-Beziehungen (bestehend in `faction_relations`) werden um wirtschaftliche Dimensionen erweitert:

```
Handelsbeziehung = Freundschaft(0-100) × Handelsbereitschaft(0-100) / 100

Handelsbereitschaft (faction_type spezifisch):
  trade    → 90  (Helion)
  science  → 60
  military → 40
  pirate   → 20 (nur Schwarzmarkt)
  ancient  → 5  (sehr selten, sehr wertvoll)
```

---

## 7. Handelsrouten & Logistik

### 7.1 Bestehende Grundlage (✅ implementiert)

- `trade_routes`-Tabelle: origin/target colony, cargo_json, interval_hours
- Player-to-Player Trade Proposals: `trade_proposals`-Tabelle
- Automatischer Dispatch über `fleet.php`

### 7.2 Erweiterungen (🎯 geplant)

#### Handelsrouten-Effizienz

```
Transportkosten pro Route:
  Basiskosten = Entfernung_in_ly × 0.1 Deuterium
  Warenverlust = Piraterie-Risiko × Warenwert × 0.02
  Zeit = Entfernung_in_ly / fleet_speed_ly_per_h
```

#### Routen-Typen (neu)

| Typ | Beschreibung | Implementierung |
|---|---|---|
| **Manuelle Route** | Spieler konfiguriert manuell (bestehend ✅) | trade_routes |
| **Automatisierte Route** | Trade Director Leader optimiert automatisch | trade_director + leader skill |
| **Fraktion-Route** | NPC-Fraktion nutzt Route, Spieler erhält Gebühr | faction_trade_routes |
| **Notfallversorgung** | Auto-Route bei Ressourcenknappheit | event-triggered |

#### Logistik-Knoten (X4 inspiriert)

Kolonien können zu **Handelszentren** aufgerüstet werden:
- **Raumhafen (Spaceport) Level 3+** → Aktiviert Logistik-Hub-Funktion
- Hub verarbeitet bis zu 10 aktive Routen gleichzeitig (ohne Hub: max 3)
- Hub-Gebühr: 2% auf durchlaufende Waren → passive Credits-Einnahme

### 7.3 Transport-Flotte (Trade Director)

Der neue **Trade Director**-Leader (✅ bereits in DB definiert als Role) bekommt wirtschaftliche Fähigkeiten:

| Skill Level | Fähigkeit |
|---|---|
| 1–3 | Routenoptimierung: Transportkosten −5% |
| 4–6 | Auto-Händler: 1 autonomes Handelsschiff aktiviert |
| 7–9 | Marktanalyse: Preisvorhersage +24h sichtbar |
| 10 | Handelsdominanz: Marktpreise um ±5% beeinflussbar |

---

## 8. Wirtschaftspolitik

### 8.1 Steuer-System

Jede Kolonie hat einstellbare Steuersätze (Victoria 3 inspiriert):

| Steuer | Bereich | Effekt auf Produktion | Effekt auf Zufriedenheit |
|---|---|---|---|
| Einkommenssteuer | 0–40% | Credits −Steuer% | Zufriedenheit −Steuer×0.3 |
| Produktionssteuer | 0–30% | Ressourcen-Output −Steuer% | Zufriedenheit −Steuer×0.2 |
| Handelssteuer | 0–25% | Import-/Export-Kosten +Steuer% | Neutral |

**Global-Optionen (Spieler-Empire-weite Politiken):**

| Politik | Voraussetzung | Bonus | Malus |
|---|---|---|---|
| **Freier Markt** | Standard | +15% Credits, +10% Handelsbeschleunigung | Keine |
| **Staatliche Subventionen** | Industriekolonie vorhanden | −20% Baukosten für Fabriken | −10% Credits-Einnahmen |
| **Merkantilismus** | Handelsabkommen ×3 | +20% Export-Einnahmen | Import um 20% teurer |
| **Autarkie** | Alle 5 Grundressourcen selbst produziert | Keine Import-Abhängigkeit | Keine Import-Möglichkeit |
| **Kriegswirtschaft** | Krieg aktiv | +30% Militär-Produktion | −20% Konsumgüter, −10% Zufriedenheit |

### 8.2 Subventionen

Spieler können bestimmte Produktionsbereiche subventionieren:

- **Agrar-Subvention:** Nahrungs-Produktionskosten −15% (Kosten: 500 Credits/Tick global)
- **Forschungs-Förderung:** Forschungs-Kit-Produktion −10%, Forschungspunkte +5% (Kosten: 300 Credits/Tick)
- **Rüstungs-Programm:** Militär-Ausrüstungs-Produktion +20%, Waffenqualität +1 Tier (Kosten: 1.000 Credits/Tick)

---

## 9. Technologie-Integration

### 9.1 Neue Forschungskategorie: ECONOMY

Die bestehende [ResearchTree.js](../../js/engine/game/ResearchTree.js) wird um die Kategorie `ECONOMY` erweitert:

```javascript
ResearchCategory.ECONOMY = 'economy'; // Handelsrouten, Märkte, Produktionsmethoden
```

### 9.2 Wirtschafts-Forschungsbaum

```
Era 1:
  economy.basic_trade          → Handelsbasis (Trade-Route +1 Slot)
  economy.metallurgy_i         → Metallurgie I (Stahl-Legierung freigeschaltet)

Era 2:
  economy.market_analysis      → Marktanalyse (Preisschwankungen 12h vorher sehen)
  economy.refined_crystals     → Kristallverarbeitung (Fokus-Kristalle freigeschaltet)
  economy.fuel_synthesis       → Treibstoffsynthese (Reaktorbrennstoff freigeschaltet)
  economy.basic_manufacturing  → Grundfertigung (Konsumgüter freigeschaltet)

Era 3:
  economy.logistics_network    → Logistik-Netz (Hub-Funktion + 5 Routen)
  economy.electronics_i        → Elektronik I (Elektronik-Bauteile freigeschaltet)
  economy.bioeconomy           → Bioökonomie (Biokompost freigeschaltet)
  economy.trade_agreements     → Handelsabkommen (Fraktions-Handelsverträge)

Era 4:
  economy.luxury_goods         → Luxusproduktion (Luxusgüter freigeschaltet)
  economy.military_industrial  → Rüstungsindustrie (Militär-Ausrüstung freigeschaltet)
  economy.research_economy     → Wissensökonomie (Forschungs-Kits freigeschaltet)
  economy.market_manipulation  → Marktmanipulation (Trade Director lvl 10 Bonus)

Era 5:
  economy.galactic_exchange    → Galaktische Börse (globaler Markt, Preisvorhersagen 48h)
  economy.post_scarcity        → Post-Knappheit (automatische Ressourcen-Balance)
```

### 9.3 Tech-Effekte auf bestehende Systeme

| Technologie | Effekt auf bestehende API |
|---|---|
| `economy.metallurgy_i` | Neue Produktionsmethode in `api/buildings.php` |
| `economy.trade_agreements` | Neue `faction_trade_contracts`-Tabelle, `api/trade.php` erweitern |
| `economy.logistics_network` | `trade_routes.max_slots` erhöhen per Forschungslevel |

---

## 10. UI/UX-Spezifikation (Frontend)

### 10.1 Wirtschafts-Dashboard (neues Floating Window)

**Window-ID:** `economy`  
**Icon:** 💹  
**Größe:** 720×500px (resizable)  
**Controller:** `EconomyController` in `js/game.js`

#### Tabs:

```
[📊 Übersicht] [🏭 Produktion] [📈 Markt] [🚀 Routen] [📜 Politik]
```

#### Tab 1: Übersicht
- Ressourcen-Flussdiagramm: Primär → Zwischen → Fertig (Sankey-ähnlich, Canvas-basiert)
- Kredite/Tick live
- Wichtigste Engpässe (fehlende Eingaben für Produktionsketten)
- Wirtschafts-Score (Effizienzwert 0–100)

#### Tab 2: Produktion
- Pro Kolonie: aktive Produktionsmethoden, Output/Tick, Energie-Verbrauch
- Gebäude-Upgrade-Vorschläge
- Produktionsmethode umschalten (dropdown per Gebäude)

#### Tab 3: Markt
- Live-Preistabelle aller handelbaren Waren
- Sparklines (letzte 24h Preisverlauf)
- Kauf/Verkauf-Buttons mit Menge-Slider
- Filter: lokaler Markt / regionaler Markt / galaktischer Markt
- Markt-Events-Ticker oben

#### Tab 4: Handelsrouten
- Liste aller aktiven Routen (wie bestehend, erweitert um Effizienz-Anzeige)
- Neue Route erstellen: visueller Wizard (Quelle → Ziel → Ware → Menge → Intervall)
- Kosten/Gewinn-Kalkulator live
- Risiko-Anzeige (Piraterie-Wahrscheinlichkeit auf Route)

#### Tab 5: Wirtschaftspolitik
- Steuer-Slider pro Kolonie oder global
- Aktivierte Politik-Optionen (Radio-Buttons)
- Subventions-Schalter mit laufenden Kosten
- Handelsabkommen mit Fraktionen anzeigen/abschließen

### 10.2 Markt-Ticker (Statuszeile)

Oben im Hauptfenster: scrollender Ticker mit aktuellen Preisbewegungen:
```
💹 Stahl +8%  |  🔷 Fokus-Kristalle −12%  |  ⚔ Militär-Ausrüstung +35%  (Galaktischer Krieg!)
```

### 10.3 Kolonie-Panel Erweiterung

Im bestehenden Kolonie-Fenster wird ein neuer Bereich **"Wirtschaft"** hinzugefügt:
- Produktionsmethoden aktiver Gebäude anzeigen/ändern
- Verbrauch vs. Produktion je Ressource (Bilanz)
- Steuer-Level per Kolonie einstellbar

### 10.4 GQUI-Konventionen

Alle neuen Komponenten folgen dem bestehenden [GQUI Fluent DOM-Builder](../../js/gq-ui.js):

```javascript
// Beispiel: Markt-Preis-Zeile
GQUI.div('market-row')
  .append(GQUI.span('resource-icon').text('⬡'))
  .append(GQUI.span('resource-name').text('Metall'))
  .append(GQUI.span('price current').text('12 Cr'))
  .append(GQUI.span('price-delta positive').text('+8%'))
  .append(GQUI.btn('Kaufen', () => openBuyDialog('metal')))
```

---

## 11. Backend-API & Datenbankschema

### 11.1 Neue Datenbanktabellen

#### `processed_goods` — Zwischenprodukt-Lager pro Kolonie

```sql
CREATE TABLE processed_goods (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    colony_id    INT NOT NULL,
    good_type    ENUM(
        'steel_alloy', 'focus_crystals', 'reactor_fuel',
        'biocompost', 'electronics_components',
        'consumer_goods', 'luxury_goods', 'military_equipment',
        'research_kits', 'colonization_packs'
    ) NOT NULL,
    quantity     DECIMAL(12,2) NOT NULL DEFAULT 0,
    capacity     DECIMAL(12,2) NOT NULL DEFAULT 5000,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (colony_id) REFERENCES colonies(id) ON DELETE CASCADE,
    UNIQUE KEY uq_colony_good (colony_id, good_type)
) ENGINE=InnoDB;
```

#### `production_methods` — Aktive Produktionsmethode pro Gebäude

```sql
CREATE TABLE production_methods (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    colony_id    INT NOT NULL,
    building_type VARCHAR(32) NOT NULL,
    method       ENUM('standard', 'efficient', 'premium') NOT NULL DEFAULT 'standard',
    set_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (colony_id) REFERENCES colonies(id) ON DELETE CASCADE,
    UNIQUE KEY uq_colony_building_method (colony_id, building_type)
) ENGINE=InnoDB;
```

#### `market_prices` — Aktuelle Marktpreise (aggregiert, stündlich aktualisiert)

```sql
CREATE TABLE market_prices (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    scope         ENUM('global', 'sector', 'system') NOT NULL DEFAULT 'global',
    scope_id      INT NULL,        -- NULL für global, system_id für system
    resource_type VARCHAR(32) NOT NULL,
    base_price    DECIMAL(10,4) NOT NULL,
    current_price DECIMAL(10,4) NOT NULL,
    supply        DECIMAL(16,2) NOT NULL DEFAULT 0,
    demand        DECIMAL(16,2) NOT NULL DEFAULT 0,
    price_mult    DECIMAL(6,4) NOT NULL DEFAULT 1.0,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_scope_resource (scope, resource_type),
    INDEX idx_scope_id (scope_id)
) ENGINE=InnoDB;
```

#### `market_transactions` — Kauf/Verkauf-History

```sql
CREATE TABLE market_transactions (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    colony_id     INT NOT NULL,
    resource_type VARCHAR(32) NOT NULL,
    direction     ENUM('buy', 'sell') NOT NULL,
    quantity      DECIMAL(12,2) NOT NULL,
    unit_price    DECIMAL(10,4) NOT NULL,
    total_credits DECIMAL(16,2) NOT NULL,
    market_scope  ENUM('local', 'regional', 'galactic') NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (colony_id)  REFERENCES colonies(id) ON DELETE CASCADE,
    INDEX idx_user_time (user_id, created_at)
) ENGINE=InnoDB;
```

#### `economy_policies` — Wirtschaftspolitik pro Spieler

```sql
CREATE TABLE economy_policies (
    user_id         INT PRIMARY KEY,
    global_policy   ENUM('free_market', 'subsidies', 'mercantilism', 'autarky', 'war_economy')
                    NOT NULL DEFAULT 'free_market',
    income_tax_pct  TINYINT UNSIGNED NOT NULL DEFAULT 15,
    prod_tax_pct    TINYINT UNSIGNED NOT NULL DEFAULT 10,
    trade_tax_pct   TINYINT UNSIGNED NOT NULL DEFAULT 5,
    subsidy_agri    TINYINT(1) NOT NULL DEFAULT 0,
    subsidy_research TINYINT(1) NOT NULL DEFAULT 0,
    subsidy_military TINYINT(1) NOT NULL DEFAULT 0,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

#### `market_events` — Wirtschaftliche Ereignisse

```sql
CREATE TABLE market_events (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    event_type    VARCHAR(32) NOT NULL,
    affected_good VARCHAR(32) DEFAULT NULL,
    price_mult    DECIMAL(5,3) NOT NULL DEFAULT 1.0,
    demand_mult   DECIMAL(5,3) NOT NULL DEFAULT 1.0,
    description   TEXT NOT NULL,
    starts_at     DATETIME NOT NULL,
    ends_at       DATETIME NOT NULL,
    INDEX idx_active (starts_at, ends_at)
) ENGINE=InnoDB;
```

#### `faction_trade_contracts` — Handelsverträge mit Fraktionen

```sql
CREATE TABLE faction_trade_contracts (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    faction_code    VARCHAR(32) NOT NULL,
    contract_type   ENUM('export', 'import', 'mutual') NOT NULL,
    resource_type   VARCHAR(32) NOT NULL,
    quantity_per_h  DECIMAL(10,2) NOT NULL,
    price_per_unit  DECIMAL(10,4) NOT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    expires_at      DATETIME DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_faction (user_id, faction_code)
) ENGINE=InnoDB;
```

### 11.2 Neue API-Endpunkte

#### `api/economy.php` — Haupt-Wirtschafts-API

| Action | Methode | Beschreibung |
|---|---|---|
| `get_overview` | GET | Wirtschafts-Dashboard-Daten (Ressourcenfluss, Credits/Tick) |
| `get_production` | GET | Produktionsmethoden aller Kolonien |
| `set_production_method` | POST | Produktionsmethode für Gebäude ändern |
| `get_processed_goods` | GET | Zwischenprodukt-Bestände per Kolonie |
| `process_goods` | POST | Manuell Produktionszyklus anstoßen (für Test/Debug) |

#### `api/market.php` — Markt-API

| Action | Methode | Beschreibung |
|---|---|---|
| `get_prices` | GET | Aktuelle Marktpreise (scope: local/regional/global) |
| `buy` | POST | Ware kaufen (resource_type, quantity, colony_id, scope) |
| `sell` | POST | Ware verkaufen (resource_type, quantity, colony_id, scope) |
| `get_history` | GET | Preis-History letzten 24h |
| `get_active_events` | GET | Aktive Markt-Events |
| `get_transactions` | GET | Eigene Transaktions-History |

#### `api/economy_policy.php` — Wirtschaftspolitik-API

| Action | Methode | Beschreibung |
|---|---|---|
| `get` | GET | Aktuelle Politiken und Steuern |
| `set_global_policy` | POST | Globale Politik wechseln |
| `set_taxes` | POST | Steuersätze anpassen |
| `toggle_subsidy` | POST | Subvention an/aus |
| `get_faction_contracts` | GET | Aktive Fraktions-Handelsverträge |
| `create_faction_contract` | POST | Neuen Vertrag mit Fraktion abschließen |
| `cancel_faction_contract` | POST | Vertrag kündigen |

### 11.3 Erweiterung bestehender APIs

#### `api/game_engine.php` — Erweiterungen

```php
/**
 * Verarbeitungsgebäude-Tick: verarbeitet Rohstoffe zu Zwischenprodukten.
 *
 * @param PDO $db       Datenbankverbindung
 * @param int $colonyId ID der zu verarbeitenden Kolonie
 * @return void
 * @throws RuntimeException bei fehlendem Eintrag in processed_goods
 */
function process_manufacturing_tick(PDO $db, int $colonyId): void {
    // Liest Produktionsmethoden aus production_methods
    // Verbraucht Primär-/Zwischenprodukte aus colonies / processed_goods
    // Schreibt Output in processed_goods
    // Berücksichtigt Energie-Balance der Kolonie
}

/**
 * Marktpreis-Update: berechnet aktuelle Preise aus Angebot und Nachfrage.
 *
 * @param PDO    $db    Datenbankverbindung
 * @param string $scope Marktebene: 'global' | 'sector' | 'system'
 * @return void
 */
function update_market_prices(PDO $db, string $scope = 'global'): void {
    // Aggregiert Angebot aus allen Kolonien (processed_goods + colonies)
    // Berechnet Nachfrage aus Pop-Bedarf + Schiffbau-Queue + Forschungs-Queue
    // Berechnet neuen Preis per Preismultiplikator-Formel
    // Schreibt in market_prices
}
```

#### `update_colony_resources()` — Erweiterung

Die bestehende Funktion wird um folgende Schritte erweitert:
1. Pop-Konsum von Konsumgütern / Luxusgütern aus `processed_goods`
2. Credits-Berechnung nach Steuerpolitik
3. Call von `process_manufacturing_tick()` für Verarbeitungsgebäude

### 11.4 Projection-System Integration

Wirtschafts-Snapshots werden in das bestehende [Projection-System](../../lib/projection_runtime.php) integriert:

```php
// scripts/project_economy_snapshot.php
// Projiziert stündlich:
//   - Marktpreise (market_prices)
//   - Wirtschafts-KPIs pro Spieler (credits_per_h, trade_volume)
//   - Fraktions-Wirtschaftsstärke

enqueue_projection_dirty('economy_snapshot', $userId, ['scope' => 'user']);
enqueue_projection_dirty('market_prices',    null,     ['scope' => 'global']);
```

---

## 12. Implementierungs-Roadmap

### Phase E1 — Grundlagen (🎯 Priorität: Hoch)
*Ziel: Infrastruktur für Zwischenprodukte und Markt*

| ID | Aufgabe | Aufwand | Status |
|---|---|---|---|
| E1.1 | DB-Migration: `processed_goods`, `production_methods` | Klein | 🔲 |
| E1.2 | DB-Migration: `economy_policies` | Klein | 🔲 |
| E1.3 | `api/economy.php`: `get_overview`, `get_production`, `set_production_method` | Mittel | 🔲 |
| E1.4 | `process_manufacturing_tick()` in `game_engine.php` (Stahl-Legierung) | Mittel | 🔲 |
| E1.5 | `update_colony_resources()` erweitern: Konsumgüter-Verbrauch durch Pops | Klein | 🔲 |
| E1.6 | ResearchTree: Kategorie ECONOMY + Era-1/2-Knoten | Mittel | 🔲 |
| E1.7 | Frontend: EconomyController Grundgerüst + Tab "Produktion" | Mittel | 🔲 |

**Definition of Done E1:**
- Stahl-Legierung wird in Metallurgie-Werken produziert
- Spieler sieht seinen Bestand an Zwischenprodukten
- Grundlegende Produktionsmethoden umschaltbar

---

### Phase E2 — Markt (💡 Priorität: Mittel)
*Ziel: Funktionierender Handelsmarkt*

| ID | Aufgabe | Aufwand | Status |
|---|---|---|---|
| E2.1 | DB-Migration: `market_prices`, `market_transactions`, `market_events` | Mittel | 🔲 |
| E2.2 | `api/market.php`: buy, sell, get_prices | Mittel | 🔲 |
| E2.3 | Marktpreis-Update-Skript (cron/projection) | Mittel | 🔲 |
| E2.4 | Markt-Events: 5 Basis-Events implementieren | Klein | 🔲 |
| E2.5 | Frontend: Markt-Tab mit Preis-Tabelle, Kauf/Verkauf | Groß | 🔲 |
| E2.6 | Fraktions-Wirtschaftsprofile in NPC-AI (`api/npc_ai.php`) | Mittel | 🔲 |

**Definition of Done E2:**
- Spieler können Ressourcen am Markt kaufen/verkaufen
- Preise reagieren dynamisch auf Angebot/Nachfrage
- Markt-Events beeinflussen Preise

---

### Phase E3 — Pop-Wirtschaft & Politik (💡 Priorität: Mittel)
*Ziel: Fertigwaren und Wirtschaftspolitik*

| ID | Aufgabe | Aufwand | Status |
|---|---|---|---|
| E3.1 | Alle Zwischenprodukte (Tier 2) + `api/economy.php` erweitern | Mittel | 🔲 |
| E3.2 | Fertigwaren (Tier 3) + Pop-Konsum-Mechanik | Groß | 🔲 |
| E3.3 | `api/economy_policy.php`: Steuern + globale Politik | Mittel | 🔲 |
| E3.4 | Pop-Zufriedenheit-Modifikator durch Konsumgüter-Versorgung | Klein | 🔲 |
| E3.5 | Frontend: Politik-Tab + Steuer-Slider | Mittel | 🔲 |
| E3.6 | ResearchTree: Era 3/4 Wirtschaftsknoten | Mittel | 🔲 |

**Definition of Done E3:**
- Pop-Zufriedenheit reagiert auf Konsumgüter-Versorgung
- Wirtschaftspolitik-Entscheidungen haben spürbare Effekte
- Fertigwaren beeinflussen Kolonie-Performance

---

### Phase E4 — Fraktionen & Handelsverträge (🔭 Priorität: Lang)
*Ziel: NPC-Ökonomie und galaktischer Markt*

| ID | Aufgabe | Aufwand | Status |
|---|---|---|---|
| E4.1 | `faction_trade_contracts`-Tabelle + API | Mittel | 🔲 |
| E4.2 | NPC-Handelsschiffe simulieren (Fraktions-Konvois) | Groß | 🔲 |
| E4.3 | Galaktischer Markt (Helion-Konföderation) | Groß | 🔲 |
| E4.4 | Trade Director Leader: Auto-Händler-Funktion | Groß | 🔲 |
| E4.5 | Markt-Manipulation-Mechanilik (Era-5-Tech) | Mittel | 🔲 |
| E4.6 | ResearchTree: Era 4/5 + `economy.galactic_exchange` | Klein | 🔲 |

**Definition of Done E4:**
- NPC-Fraktionen handeln aktiv auf dem Markt
- Spieler können Langzeit-Handelsverträge mit Fraktionen abschließen
- Trade Director Leader hat wirtschaftliche Gameplay-Wirkung

---

## 13. Balancing-Grundsätze

### 13.1 Wirtschaft als Mittel, nicht als Selbstzweck

- Wirtschaft unterstützt Schiffbau, Forschung und Expansion
- Ein Spieler der Wirtschaft ignoriert, kann noch kompetitiv sein (aber langsamer)
- Wirtschafts-Optimierung gibt 15–30% Produktionsvorteil gegenüber Basisstrategie

### 13.2 Preis-Volatilität

- Marktpreise sollten **moderat volatil** sein (±30% bei normalem Spielverlauf)
- Extrempreise (+200%) nur bei dramatischen Events (Krieg, Seuche)
- Spieler sollten auf Preistrends reagieren können (Vorausplanung ≥ 30 Minuten)

### 13.3 Ressourcen-Knappheit

```
Ziel-Knappheitsindex (pro Ressource):
  Sehr knapp  (>200% Nachfrage/Angebot): selten, max 10% der Spielzeit
  Knapp       (120–200%):                ca. 25% der Spielzeit
  Ausgeglichen (80–120%):                ca. 50% der Spielzeit
  Überschuss  (<80%):                    ca. 15% der Spielzeit
```

### 13.4 Einsteiger-Freundlichkeit

- Zwischenprodukte werden erst durch Forschung (Era 2) freigeschalten
- Fertigwaren erst Era 3 verfügbar
- Automatischer Handel (Trade Director) ab Leader-Level 4 → Micromanagement optional

### 13.5 Spieler-zu-Spieler-Balance

- Kein Monopol-Schutz auf kleinen Märkten → Wettbewerb erwünscht
- Großspieler können Preise beeinflussen, aber nicht vollständig kontrollieren (NPC-Fraktionen als Puffer)
- Neue Spieler erhalten 72h "Newcomer Shield" auf Handelstransaktionen (kein Unterbietungs-Angriff)

---

## 14. Offene Design-Fragen

| # | Frage | Optionen | Priorität |
|---|---|---|---|
| OD-1 | Wie wird **Energie** als Ressource in Produktionsketten eingesetzt? (Energie ist derzeit ein Kolonie-Attribut, keine handelbare Ressource) | A: Energie bleibt intern, wird nur als Produktionskosten abgezogen · B: Energie wird handelbar als "Energiezellen" | Hoch |
| OD-2 | Sollen **Seltene Erden** durch **Spezial-Ressourcen pro Fraktion** ersetzt oder ergänzt werden? (z.B. Aethernox-Graviton, Myr'Keth-Bio-Metall) | A: Seltene Erden als Sammelkategorie behalten · B: 3–5 spezifische seltene Materialien (wie X4: Terranite, Nividium) | Mittel |
| OD-3 | **Dunkle Materie als Wirtschafts-Währung?** Soll DM Teil des Wirtschaftssystems werden oder Premium-Währung bleiben? | A: DM als ultraseltene Handelsware (nicht kaufbar) · B: DM als Premiumwährung (Status quo) | Hoch |
| OD-4 | **Automatisierungsgrad:** Wie viel soll der Trade Director automatisieren? | A: Nur Kosten-Optimierung · B: Vollautomatisches Handeln ohne Spieler-Input | Mittel |
| OD-5 | **Inflation:** Soll es eine Credit-Inflation geben, um Ressourcenansammlungen zu begrenzen? | A: Keine Inflation (simpel) · B: Jährliche Inflation 2–5% (Victoria 3-ähnlich) | Niedrig |
| OD-6 | **Schwarzmarkt-Risiko:** Sollen Khar'Morr-Käufe Konsequenzen haben (Ruf-Verlust bei anderen Fraktionen)? | A: Anonym, kein Ruf-Effekt · B: Tracking: −5 Ansehen bei Konvergenz pro Kauf | Mittel |

---

## Anhang A — Glossar

| Begriff | Definition |
|---|---|
| **Angebot** | Gesamte verfügbare Menge einer Ressource auf dem Markt (Spieler + NPC) |
| **Nachfrage** | Gesamter Bedarf (Pop-Konsum + Schiffbau + Forschung + NPC-Käufe) |
| **Preismultiplikator** | Faktor, mit dem der Basispreis multipliziert wird |
| **Produktionsmethode** | Wählbares Produktionsverfahren eines Verarbeitungsgebäudes |
| **Zwischenprodukt** | Tier-2-Ressource, aus Primärressourcen gefertigt |
| **Fertigware** | Tier-3-Ressource, konsumierbar von Pops oder für Militär |
| **Logistik-Hub** | Raumhafen Lvl 3+, der mehr Handelsrouten und Durchsatz ermöglicht |
| **Trade Director** | Leader-Rolle für Wirtschafts-Automatisierung |
| **Konvoi** | NPC-Handelsflotte, die autonom zwischen Märkten navigiert |
| **Handelsabkommen** | Fraktionsvertrag, der Handelskonditionen regelt |

## Anhang B — Integration mit bestehenden Systemen

| Bestehendes System | Integrationspunkt | Änderungsumfang |
|---|---|---|
| `ColonySimulation.js` | Pop-Konsum von Konsumgütern, neue Job-Typen | Mittel |
| `ResearchTree.js` | Neue Kategorie ECONOMY, 12 neue Knoten | Klein |
| `BattleSimulator.js` | Militär-Ausrüstung beeinflusst Truppen-Stats | Klein |
| `EventSystem.js` | Markt-Events als Journal-Einträge | Klein |
| `api/game_engine.php` | `update_colony_resources()` + `process_manufacturing_tick()` | Mittel |
| `api/trade.php` | Routen-Effizienz + Fraktions-Kontrakte | Mittel |
| `api/npc_ai.php` | Fraktions-Wirtschaftsprofile + Konvoi-Logik | Groß |
| `lib/projection_runtime.php` | Wirtschafts-Snapshots (stündlich) | Klein |

---

*Dieses Dokument ist die verbindliche Design-Grundlage für die Wirtschaftssystem-Implementierung in GalaxyQuest.*  
*Änderungen müssen im Changelog vermerkt und mit dem Team abgestimmt werden.*

**Verwandte Dokumente:**
- [GAMEDESIGN.md](GAMEDESIGN.md) — Haupt-GDD
- [FUTURE_ENHANCEMENTS.md](../technical/FUTURE_ENHANCEMENTS.md) — Feature-Roadmap
- [FTL_DRIVE_DESIGN.md](FTL_DRIVE_DESIGN.md) — FTL-System Design
- [GAMEPLAY_DATA_MODEL.md](GAMEPLAY_DATA_MODEL.md) — Datenbankschema
- [VESSEL_MODULE_BLUEPRINT_DESIGN.md](VESSEL_MODULE_BLUEPRINT_DESIGN.md) — Schiffsmodule
