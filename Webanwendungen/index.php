<?php
require_once __DIR__ . '/datenbank.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (!isset($_SESSION['formular_token'])) {
    $_SESSION['formular_token'] = bin2hex(random_bytes(24));
}

function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function date_de($value): string
{
    if (!$value) {
        return '–';
    }
    try {
        return (new DateTimeImmutable((string) $value))->format('d.m.Y');
    } catch (Exception $e) {
        return (string) $value;
    }
}

function date_time_de($value): string
{
    if (!$value) {
        return '–';
    }
    try {
        return (new DateTimeImmutable((string) $value))->format('d.m.Y H:i');
    } catch (Exception $e) {
        return (string) $value;
    }
}

function required_int($value): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($number === false) {
        throw new InvalidArgumentException('Bitte einen gültigen Datensatz auswählen.');
    }
    return (int) $number;
}

function valid_day(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value && $value <= date('Y-m-d');
}

function valid_time(string $value): ?string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if ($d === false || $d->format('Y-m-d\TH:i') !== $value) {
        return null;
    }
    return $d->format('Y-m-d H:i:s');
}

function get_one(PDO $db, string $sql, array $params = []): ?array
{
    $s = $db->prepare($sql);
    $s->execute($params);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    return $r === false ? null : $r;
}

$patientId = filter_input(INPUT_GET, 'patient', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$suche = trim((string) ($_GET['suche'] ?? ''));
$formular = (string) ($_GET['formular'] ?? '');
$fehler = '';
$werte = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = (string) ($_POST['aktion'] ?? '');
    $werte = $_POST;
    $patientId = (int) ($_POST['patient_id'] ?? 0);
    $formular = $aktion;
    try {
        if (!hash_equals($_SESSION['formular_token'], (string) ($_POST['formular_token'] ?? ''))) {
            throw new InvalidArgumentException('Die Sitzung ist abgelaufen. Bitte die Seite neu laden.');
        }
        if ($aktion === 'patient_anlegen') {
            $v = trim((string) ($_POST['vorname'] ?? ''));
            $n = trim((string) ($_POST['nachname'] ?? ''));
            $g = trim((string) ($_POST['geburtsdatum'] ?? ''));
            if ($v === '' || $n === '' || strlen($v) > 100 || strlen($n) > 100 || !valid_day($g)) {
                throw new InvalidArgumentException('Bitte einen Vor- und Nachnamen sowie ein gültiges Geburtsdatum eingeben.');
            }
            $s = $hausarzt->prepare('INSERT INTO patient (vorname, nachname, geburtsdatum) VALUES (?, ?, ?)');
            $s->execute([$v, $n, $g]);
            $patientId = (int) $hausarzt->lastInsertId();
            $meldung = 'Patient erfolgreich angelegt.';
        } elseif ($aktion === 'encounter_anlegen') {
            $patientId = required_int($_POST['patient_id'] ?? null);
            $arztId = required_int($_POST['arzt_id'] ?? null);
            $grund = trim((string) ($_POST['untersuchungsgrund'] ?? ''));
            $begonnen = valid_time((string) ($_POST['begonnen_am'] ?? ''));
            if (!$begonnen || $grund === '' || strlen($grund) > 250) {
                throw new InvalidArgumentException('Bitte Datum, Uhrzeit und einen Untersuchungsgrund angeben.');
            }
            if (!get_one($hausarzt, 'SELECT patient_id FROM patient WHERE patient_id=?', [$patientId])) {
                throw new InvalidArgumentException('Patient nicht gefunden.');
            }
            if (!get_one($hausarzt, 'SELECT arzt_id FROM arzt WHERE arzt_id=?', [$arztId])) {
                throw new InvalidArgumentException('Bitte einen gültigen Arzt auswählen.');
            }
            $s = $hausarzt->prepare('INSERT INTO encounter (patient_id, arzt_id, untersuchungsgrund, begonnen_am, status) VALUES (?, ?, ?, ?, ?)');
            $s->execute([$patientId, $arztId, $grund, $begonnen, 'offen']);
            $meldung = 'Arztbesuch erfolgreich gespeichert.';
        } elseif ($aktion === 'encounter_bearbeiten') {
            $patientId = required_int($_POST['patient_id'] ?? null);
            $encounterId = required_int($_POST['encounter_id'] ?? null);
            $grund = trim((string) ($_POST['untersuchungsgrund'] ?? ''));
            if ($grund === '' || strlen($grund) > 250) {
                throw new InvalidArgumentException('Bitte einen Untersuchungsgrund mit maximal 250 Zeichen eingeben.');
            }
            $besuch = get_one($hausarzt, 'SELECT encounter_id, untersuchungsgrund FROM encounter WHERE encounter_id=? AND patient_id=?', [$encounterId, $patientId]);
            if (!$besuch) {
                throw new InvalidArgumentException('Dieser Arztbesuch gehört nicht zum ausgewählten Patienten.');
            }
            if ($besuch['untersuchungsgrund'] === $grund) {
                $meldung = 'Der Untersuchungsgrund ist unverändert.';
            } else {
                $s = $hausarzt->prepare('UPDATE encounter SET untersuchungsgrund=? WHERE encounter_id=? AND patient_id=?');
                $s->execute([$grund, $encounterId, $patientId]);
                $meldung = 'Untersuchungsgrund erfolgreich aktualisiert.';
            }
        } elseif ($aktion === 'laborergebnis_anlegen') {
            $patientId = required_int($_POST['patient_id'] ?? null);
            $encounterId = required_int($_POST['encounter_id'] ?? null);
            $laborId = required_int($_POST['labor_id'] ?? null);
            $testCode = (string) ($_POST['test_code'] ?? '');
            $tests = [
                'MASERN_IGG' => 'Masern-IgG',
                'ROETELN_IGG' => 'Röteln-IgG',
                'VARIZELLEN_IGG' => 'Varizellen-IgG',
                'ANTI_HBS' => 'Hepatitis-B-Anti-HBs'
            ];
            $einheit = trim((string) ($_POST['einheit'] ?? ''));
            $eingabe = trim((string) ($_POST['ergebnis'] ?? ''));
            if (!isset($tests[$testCode]) || $eingabe === '' || strlen($eingabe) > 160 || strlen($einheit) > 50) {
                throw new InvalidArgumentException('Bitte Antikörperart und gültiges Ergebnis eingeben.');
            }
            $zahl = null;
            $ergebnisText = null;
            if (preg_match('/^[0-9]+(?:[.,][0-9]{1,4})?$/', $eingabe)) {
                $zahl = (float) str_replace(',', '.', $eingabe);
                if ($zahl > 9999999999) {
                    throw new InvalidArgumentException('Der Messwert ist zu groß.');
                }
            } else {
                $ergebnisText = $eingabe;
            }
            $encounter = get_one($hausarzt, 'SELECT e.encounter_id, e.patient_id, e.arzt_id, e.begonnen_am, p.vorname, p.nachname, p.geburtsdatum, a.vorname AS arzt_vorname, a.nachname AS arzt_nachname FROM encounter e JOIN patient p ON p.patient_id=e.patient_id JOIN arzt a ON a.arzt_id=e.arzt_id WHERE e.encounter_id=? AND e.patient_id=?', [$encounterId, $patientId]);
            $labor = get_one($hausarzt, 'SELECT labor_id, labor_name FROM labor_db.labor WHERE labor_id=?', [$laborId]);
            if (!$encounter || !$labor) {
                throw new InvalidArgumentException('Der Arztbesuch oder das Labor wurde nicht gefunden.');
            }
            $jetzt = date('Y-m-d H:i:s');
            $kennung = strtoupper(bin2hex(random_bytes(8)));
            $hausarzt->beginTransaction();
            try {
                $s = $hausarzt->prepare('INSERT INTO laborauftrag (patient_id, encounter_id, arzt_id, klinische_fragestellung, aerztliche_anordnung, status, angeordnet_am) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$patientId, $encounterId, $encounter['arzt_id'], 'Demonstration einer Antikörperbestimmung', $tests[$testCode], 'uebermittelt', $jetzt]);
                $auftragId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO laborauftrag_test (auftrag_id, test_code, test_name) VALUES (?, ?, ?)');
                $s->execute([$auftragId, $testCode, $tests[$testCode]]);
                $testId = (int) $hausarzt->lastInsertId();
                $barcode = 'DEMO-' . $kennung;
                $s = $hausarzt->prepare('INSERT INTO blutprobe (auftrag_id, proben_barcode, probenart, status, entnommen_am) VALUES (?, ?, ?, ?, ?)');
                $s->execute([$auftragId, $barcode, 'Blut', 'analysiert', $jetzt]);
                $probeId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.labor_patient (quellsystem, externe_patient_id, vorname, nachname, geburtsdatum) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE labor_patient_id=LAST_INSERT_ID(labor_patient_id)');
                $s->execute(['hausarzt_db', $patientId, $encounter['vorname'], $encounter['nachname'], $encounter['geburtsdatum']]);
                $laborPatientId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.laborauftrag_lis (labor_patient_id, labor_id, quellsystem, externe_auftrag_id, externe_arzt_id, anfordernder_arzt_name, status, angeordnet_am, im_labor_eingegangen_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$laborPatientId, $laborId, 'hausarzt_db', $auftragId, $encounter['arzt_id'], $encounter['arzt_vorname'].' '.$encounter['arzt_nachname'], 'eingegangen', $jetzt, $jetzt]);
                $lisId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.laborauftrag_test_lis (labor_auftrag_id, externe_auftrag_test_id, test_code, test_name) VALUES (?, ?, ?, ?)');
                $s->execute([$lisId, $testId, $testCode, $tests[$testCode]]);
                $lisTestId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.laborprobe (labor_auftrag_id, externe_probe_id, proben_barcode, probenart, entnommen_am, eingegangen_am, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$lisId, $probeId, $barcode, 'Blut', $jetzt, $jetzt, 'analysiert']);
                $laborProbeId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.laborergebnis (labor_probe_id, labor_test_id, antikoerperart, test_code, messwert, ergebnis_text, einheit, bewertung, messmethode, ergebnis_status, gemessen_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$laborProbeId, $lisTestId, $tests[$testCode], $testCode, $zahl, $ergebnisText, $einheit ?: null, 'Fiktiver Demowert – keine medizinische Bewertung', 'Demo-Eingabe', 'vorlaeufig', $jetzt]);
                $laborErgebnisId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.laborbefund (labor_auftrag_id, labor_id, befundnummer, gesamtbewertung, freigabestatus) VALUES (?, ?, ?, ?, ?)');
                $s->execute([$lisId, $laborId, 'DEMO-BEF-' . $kennung, 'Synthetischer Befund, nicht freigegeben', 'vorlaeufig']);
                $laborBefundId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO labor_db.befund_ergebnis (befund_id, ergebnis_id) VALUES (?, ?)');
                $s->execute([$laborBefundId, $laborErgebnisId]);
                $s = $hausarzt->prepare('INSERT INTO empfangener_befund (patient_id, encounter_id, auftrag_id, externe_befund_id, labor_name, gesamtbewertung, befundstatus, empfangen_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$patientId, $encounterId, $auftragId, (string) $laborBefundId, $labor['labor_name'], 'Synthetischer Demobefund', 'vorlaeufig', $jetzt]);
                $hausarztBefundId = (int) $hausarzt->lastInsertId();
                $s = $hausarzt->prepare('INSERT INTO empfangenes_laborergebnis (befund_id, probe_id, auftrag_test_id, externe_ergebnis_id, test_code, antikoerperart, messwert, ergebnis_text, einheit, bewertung, messmethode, gemessen_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$hausarztBefundId, $probeId, $testId, (string) $laborErgebnisId, $testCode, $tests[$testCode], $zahl, $ergebnisText, $einheit ?: null, 'Synthetischer Demowert', 'Demo-Eingabe', $jetzt]);
                $hausarzt->commit();
            } catch (Throwable $e) {
                if ($hausarzt->inTransaction()) {
                    $hausarzt->rollBack();
                }
                throw $e;
            }
            $meldung = 'Antikörperergebnis für den ausgewählten Arztbesuch gespeichert.';
        } else {
            throw new InvalidArgumentException('Ungültige Formularaktion.');
        }
        $_SESSION['formular_token'] = bin2hex(random_bytes(24));
        $_SESSION['hinweis'] = $meldung;
        header('Location: index.php?patient=' . $patientId, true, 303);
        exit;
    } catch (InvalidArgumentException $e) {
        $fehler = $e->getMessage();
    } catch (PDOException $e) {
        $fehler = 'Der Eintrag konnte nicht gespeichert werden. Bitte die Eingaben und Datenbankverbindung prüfen.';
        error_log('MEDIS: ' . $e->getMessage());
    } catch (Throwable $e) {
        $fehler = 'Beim Speichern ist ein Fehler aufgetreten.';
        error_log('MEDIS: ' . $e->getMessage());
    }
}

$hinweis = (string) ($_SESSION['hinweis'] ?? '');
unset($_SESSION['hinweis']);
$patienten = [];
$patient = null;
$besuche = [];
$ergebnisse = [];
$aerzte = [];
$labore = [];
$ladefehler = '';

try {
    $aerzte = $hausarzt->query('SELECT arzt_id, titel, vorname, nachname FROM arzt ORDER BY nachname, vorname')->fetchAll();
    $labore = $hausarzt->query('SELECT labor_id, labor_name FROM labor_db.labor ORDER BY labor_name')->fetchAll();
    if ($suche !== '') {
        $s = $hausarzt->prepare("SELECT patient_id, vorname, nachname, geburtsdatum, patientenstatus FROM patient WHERE vorname LIKE :v OR nachname LIKE :n OR CONCAT(vorname, ' ', nachname) LIKE :g ORDER BY nachname, vorname LIMIT 50");
        $q = '%' . $suche . '%';
        $s->execute(['v' => $q, 'n' => $q, 'g' => $q]);
    } else {
        $s = $hausarzt->query('SELECT patient_id, vorname, nachname, geburtsdatum, patientenstatus FROM patient ORDER BY nachname, vorname LIMIT 50');
    }
    $patienten = $s->fetchAll();
    if ($patientId > 0) {
        $patient = get_one($hausarzt, 'SELECT patient_id, titel, vorname, nachname, geburtsdatum, geburtsort, sozialversicherungsnummer, patientenstatus FROM patient WHERE patient_id=?', [$patientId]);
        if ($patient) {
            $s = $hausarzt->prepare('SELECT e.encounter_id, e.untersuchungsgrund, e.begonnen_am, e.status, a.titel AS arzt_titel, a.vorname AS arzt_vorname, a.nachname AS arzt_nachname FROM encounter e JOIN arzt a ON a.arzt_id=e.arzt_id WHERE e.patient_id=? ORDER BY e.begonnen_am DESC LIMIT 50');
            $s->execute([$patientId]);
            $besuche = $s->fetchAll();
            $s = $hausarzt->prepare('SELECT e.encounter_id, e.begonnen_am, l.antikoerperart, l.messwert, l.ergebnis_text, l.einheit, l.bewertung, b.befundstatus FROM empfangenes_laborergebnis l JOIN empfangener_befund b ON b.befund_id=l.befund_id JOIN encounter e ON e.encounter_id=b.encounter_id WHERE b.patient_id=? AND e.patient_id=b.patient_id ORDER BY l.ergebnis_id DESC LIMIT 50');
            $s->execute([$patientId]);
            $ergebnisse = $s->fetchAll();
        }
    }
} catch (PDOException $e) {
    $ladefehler = 'Die Daten konnten nicht geladen werden. Bitte die Datenbankverbindung überprüfen.';
    error_log('MEDIS: ' . $e->getMessage());
}

$aktuellesFormular = $fehler !== '' ? $formular : (string) ($_GET['formular'] ?? '');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patientenverwaltung | Medizinische Informationssysteme</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <a class="brand" href="index.php"><span class="brand-icon">+</span><span><strong>MEDIS</strong><small>Informationssystem</small></span></a>
        <div class="sidebar-label">VERWALTUNG</div>
        <nav class="navigation"><a class="nav-link active" href="index.php"><span class="nav-icon">▦</span> Patienten</a></nav>
        <div class="sidebar-footer"><span class="status-dot"></span> Lehrprojekt · MySQL</div>
    </aside>
    <main class="main">
        <header class="topbar"><span>Medizinische Informationssysteme <span class="topbar-separator">/</span> Patienten</span><span class="topbar-tag">Programming Lab II</span></header>
        <div class="content">
            <div class="page-heading">
                <div><p class="eyebrow">HAUSARZTPRAXIS</p><h1>Patientenverwaltung</h1><p class="subtitle">Patienten finden, Arztbesuche dokumentieren und Antikörperwerte erfassen.</p></div>
                <div class="heading-actions"><a class="new-patient-button" href="index.php?formular=patient_anlegen">+ Patient anlegen</a><span class="pill">Demo-System</span></div>
            </div>
            <?php if ($hinweis !== ''): ?><div class="notice" role="status"><?= h($hinweis) ?></div><?php endif; ?>
            <?php if ($fehler !== ''): ?><div class="form-error global-error" role="alert"><?= h($fehler) ?></div><?php endif; ?>
            <?php if ($ladefehler !== ''): ?><div class="alert" role="alert"><?= h($ladefehler) ?></div><?php endif; ?>
            <?php if ($aktuellesFormular === 'patient_anlegen'): ?>
                <section class="panel form-panel">
                    <div class="panel-heading"><h2>Neuen Patienten anlegen</h2><p>Vorname, Nachname und Geburtsdatum sind Pflichtfelder.</p></div>
                    <form method="post" action="index.php" class="data-form">
                        <input type="hidden" name="aktion" value="patient_anlegen"><input type="hidden" name="formular_token" value="<?= h($_SESSION['formular_token']) ?>">
                        <label>Vorname<input name="vorname" required maxlength="100" value="<?= h($werte['vorname'] ?? '') ?>"></label>
                        <label>Nachname<input name="nachname" required maxlength="100" value="<?= h($werte['nachname'] ?? '') ?>"></label>
                        <label>Geburtsdatum<input type="date" name="geburtsdatum" required max="<?= date('Y-m-d') ?>" value="<?= h($werte['geburtsdatum'] ?? '') ?>"></label>
                        <div class="form-actions"><a class="cancel-button" href="index.php">Abbrechen</a><button type="submit">Patient speichern</button></div>
                    </form>
                </section>
            <?php endif; ?>
            <div class="workspace">
                <section class="panel list-panel">
                    <div class="panel-heading"><h2>Patienten</h2><p><?= count($patienten) ?> <?= $suche !== '' ? 'Suchergebnisse' : 'Einträge angezeigt' ?></p></div>
                    <form class="search" method="get" action="index.php"><label class="sr-only" for="suche">Patienten suchen</label><input id="suche" name="suche" type="search" value="<?= h($suche) ?>" placeholder="Name oder Nachname suchen" maxlength="100"><button type="submit">Suchen</button></form>
                    <?php if ($suche !== ''): ?><a class="clear-link" href="index.php">Suche zurücksetzen</a><?php endif; ?>
                    <?php if (!$patienten): ?><div class="empty">Keine passenden Patienten gefunden.</div><?php else: ?>
                        <div class="patient-list">
                            <?php foreach ($patienten as $p): ?>
                                <?php $link = 'index.php?' . http_build_query(['patient' => (int) $p['patient_id']] + ($suche !== '' ? ['suche' => $suche] : [])); ?>
                                <a class="patient-row <?= $patient && (int) $patient['patient_id'] === (int) $p['patient_id'] ? 'selected' : '' ?>" href="<?= h($link) ?>">
                                    <span class="avatar"><?= h(strtoupper(substr((string) $p['vorname'], 0, 1) . substr((string) $p['nachname'], 0, 1))) ?></span>
                                    <span class="patient-info"><strong><?= h($p['vorname'] . ' ' . $p['nachname']) ?></strong><small>Geb. <?= h(date_de($p['geburtsdatum'])) ?> · ID <?= (int) $p['patient_id'] ?></small></span><span class="chevron">›</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <section class="panel detail-panel">
                    <?php if (!$patient): ?>
                        <div class="detail-empty"><div class="detail-empty-icon">✚</div><h2>Patient auswählen</h2><p>Wähle links einen Patienten aus, um die Stammdaten, Arztbesuche und Laborergebnisse anzuzeigen.</p></div>
                    <?php else: ?>
                        <div class="detail-header"><div><p class="eyebrow">PATIENTENAKTE</p><h2><?= h(trim(($patient['titel'] ?? '') . ' ' . $patient['vorname'] . ' ' . $patient['nachname'])) ?></h2><span class="record-number">Patienten-ID <?= (int) $patient['patient_id'] ?></span></div><span class="state-pill"><?= h($patient['patientenstatus']) ?></span></div>
                        <h3 class="section-title">Stammdaten</h3>
                        <dl class="details-grid">
                            <div><dt>Vorname</dt><dd><?= h($patient['vorname']) ?></dd></div><div><dt>Nachname</dt><dd><?= h($patient['nachname']) ?></dd></div>
                            <div><dt>Geburtsdatum</dt><dd><?= h(date_de($patient['geburtsdatum'])) ?></dd></div><div><dt>Geburtsort</dt><dd><?= h($patient['geburtsort'] ?: '–') ?></dd></div>
                            <div><dt>Sozialversicherungsnummer</dt><dd><?= h($patient['sozialversicherungsnummer'] ?: '–') ?></dd></div><div><dt>Status</dt><dd><?= h($patient['patientenstatus']) ?></dd></div>
                        </dl>
                        <div class="visits-heading"><h3 class="section-title">Arztbesuche</h3><span class="visit-count"><?= count($besuche) ?></span><a class="mini-action" href="index.php?patient=<?= (int) $patientId ?>&formular=encounter_anlegen">+ Arztbesuch</a></div>
                        <?php if (!$besuche): ?><div class="empty visits-empty">Für diesen Patienten sind noch keine Arztbesuche gespeichert.</div><?php else: ?>
                            <div class="visits"><?php foreach ($besuche as $b): ?><article class="visit"><div class="visit-main"><strong><?= h($b['untersuchungsgrund']) ?></strong><small><?= h(date_time_de($b['begonnen_am'])) ?></small></div><div class="visit-meta"><span><?= h(trim(($b['arzt_titel'] ?? '') . ' ' . $b['arzt_vorname'] . ' ' . $b['arzt_nachname'])) ?></span><span class="visit-status"><?= h($b['status']) ?></span><a class="mini-action" href="index.php?patient=<?= (int) $patientId ?>&formular=encounter_bearbeiten&encounter=<?= (int) $b['encounter_id'] ?>">Bearbeiten</a></div></article>
                                <?php if ($aktuellesFormular === 'encounter_bearbeiten' && (int) ($werte['encounter_id'] ?? $_GET['encounter'] ?? 0) === (int) $b['encounter_id']): ?>
                                    <form class="data-form encounter-edit-form" method="post" action="index.php">
                                        <input type="hidden" name="aktion" value="encounter_bearbeiten">
                                        <input type="hidden" name="formular_token" value="<?= h($_SESSION['formular_token']) ?>">
                                        <input type="hidden" name="patient_id" value="<?= (int) $patientId ?>">
                                        <input type="hidden" name="encounter_id" value="<?= (int) $b['encounter_id'] ?>">
                                        <label>Untersuchungsgrund<input type="text" name="untersuchungsgrund" maxlength="250" required value="<?= h($werte['untersuchungsgrund'] ?? $b['untersuchungsgrund']) ?>"></label>
                                        <div class="form-actions"><a class="cancel-button" href="index.php?patient=<?= (int) $patientId ?>">Abbrechen</a><button type="submit">Änderung speichern</button></div>
                                    </form>
                                <?php endif; ?>
                            <?php endforeach; ?></div>
                        <?php endif; ?>
                        <div class="visits-heading"><h3 class="section-title">Antikörperergebnisse</h3><span class="visit-count"><?= count($ergebnisse) ?></span><a class="mini-action" href="index.php?patient=<?= (int) $patientId ?>&formular=laborergebnis_anlegen">+ Ergebnis</a></div>
                        <?php if (!$ergebnisse): ?><div class="empty visits-empty">Noch keine Antikörperergebnisse gespeichert.</div><?php else: ?>
                            <div class="results-list"><?php foreach ($ergebnisse as $r): ?><div class="result-row"><div><strong><?= h($r['antikoerperart']) ?></strong><small>Arztbesuch #<?= (int) $r['encounter_id'] ?> · <?= h(date_time_de($r['begonnen_am'])) ?></small></div><div class="result-value"><?= $r['messwert'] !== null ? h($r['messwert']) : h($r['ergebnis_text']) ?> <?= h($r['einheit']) ?><small><?= h($r['befundstatus']) ?></small></div></div><?php endforeach; ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
            <?php if ($patient && $aktuellesFormular === 'encounter_anlegen'): ?>
                <section class="panel form-panel after-workspace"><div class="panel-heading"><h2>Arztbesuch anlegen</h2><p>Für <?= h($patient['vorname'] . ' ' . $patient['nachname']) ?></p></div>
                    <form class="data-form" method="post" action="index.php">
                        <input type="hidden" name="aktion" value="encounter_anlegen"><input type="hidden" name="formular_token" value="<?= h($_SESSION['formular_token']) ?>"><input type="hidden" name="patient_id" value="<?= (int) $patientId ?>">
                        <label>Behandelnder Arzt<select name="arzt_id" required><option value="">Arzt auswählen</option><?php foreach ($aerzte as $arzt): ?><option value="<?= (int) $arzt['arzt_id'] ?>" <?= (string) ($werte['arzt_id'] ?? '') === (string) $arzt['arzt_id'] ? 'selected' : '' ?>><?= h(trim(($arzt['titel'] ?? '') . ' ' . $arzt['vorname'] . ' ' . $arzt['nachname'])) ?></option><?php endforeach; ?></select></label>
                        <label>Untersuchungsgrund<input name="untersuchungsgrund" maxlength="250" required value="<?= h($werte['untersuchungsgrund'] ?? 'Antikörperstatus überprüfen') ?>"></label>
                        <label>Datum und Uhrzeit<input type="datetime-local" name="begonnen_am" required value="<?= h($werte['begonnen_am'] ?? date('Y-m-d\TH:i')) ?>"></label>
                        <div class="form-actions"><a class="cancel-button" href="index.php?patient=<?= (int) $patientId ?>">Abbrechen</a><button type="submit">Arztbesuch speichern</button></div>
                    </form>
                </section>
            <?php endif; ?>
            <?php if ($patient && $aktuellesFormular === 'laborergebnis_anlegen'): ?>
                <section class="panel form-panel after-workspace"><div class="panel-heading"><h2>Antikörperergebnis erfassen</h2><p>Fiktiver Demowert, einem bestehenden Arztbesuch zugeordnet.</p></div>
                    <form class="data-form" method="post" action="index.php">
                        <input type="hidden" name="aktion" value="laborergebnis_anlegen"><input type="hidden" name="formular_token" value="<?= h($_SESSION['formular_token']) ?>"><input type="hidden" name="patient_id" value="<?= (int) $patientId ?>">
                        <label>Arztbesuch<select name="encounter_id" required><option value="">Arztbesuch auswählen</option><?php foreach ($besuche as $b): ?><option value="<?= (int) $b['encounter_id'] ?>" <?= (string) ($werte['encounter_id'] ?? '') === (string) $b['encounter_id'] ? 'selected' : '' ?>>#<?= (int) $b['encounter_id'] ?> · <?= h(date_time_de($b['begonnen_am'])) ?> · <?= h($b['untersuchungsgrund']) ?></option><?php endforeach; ?></select></label>
                        <label>Labor<select name="labor_id" required><option value="">Labor auswählen</option><?php foreach ($labore as $labor): ?><option value="<?= (int) $labor['labor_id'] ?>" <?= (string) ($werte['labor_id'] ?? '') === (string) $labor['labor_id'] ? 'selected' : '' ?>><?= h($labor['labor_name']) ?></option><?php endforeach; ?></select></label>
                        <label>Untersuchung<select name="test_code" required><?php foreach (['MASERN_IGG'=>'Masern-IgG', 'ROETELN_IGG'=>'Röteln-IgG', 'VARIZELLEN_IGG'=>'Varizellen-IgG', 'ANTI_HBS'=>'Hepatitis-B-Anti-HBs'] as $code => $name): ?><option value="<?= h($code) ?>" <?= (string) ($werte['test_code'] ?? 'MASERN_IGG') === $code ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?></select></label>
                        <label>Messwert oder Ergebnistext<input name="ergebnis" maxlength="160" placeholder="z. B. positiv oder 125" required value="<?= h($werte['ergebnis'] ?? '') ?>"></label>
                        <label>Einheit (optional)<input name="einheit" maxlength="50" placeholder="z. B. mIU/mL" value="<?= h($werte['einheit'] ?? '') ?>"></label>
                        <p class="form-note">Es werden ausschließlich synthetische Demowerte gespeichert. Es erfolgt keine echte Laboranalyse, medizinische Bewertung oder Befundfreigabe.</p>
                        <div class="form-actions"><a class="cancel-button" href="index.php?patient=<?= (int) $patientId ?>">Abbrechen</a><button type="submit" <?= !$besuche || !$labore ? 'disabled' : '' ?>>Ergebnis speichern</button></div>
                    </form>
                    <?php if (!$besuche): ?><p class="inline-hint">Bitte zuerst einen Arztbesuch anlegen.</p><?php endif; ?>
                    <?php if (!$labore): ?><p class="inline-hint">Es muss bereits ein Labor in labor_db.labor vorhanden sein.</p><?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>
