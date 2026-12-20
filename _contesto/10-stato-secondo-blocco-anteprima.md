// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Stato del secondo blocco dell'anteprima: 3.4–3.7

> Direttiva concordata: non usare SQLite. I test sono stati adeguati a KernelTestCase e a MySQL/MariaDB tramite la connessione del progetto; l'esecuzione dell'utente è riportata in fondo. Vedere il documento 07 per l'obbligo di conformità e di comunicazione preventiva prima di introdurre strumenti o approcci diversi dal progetto.

## Implementato

- Scansione delle tabelle del database corrente tramite SchemaManager DBAL, limitata al prefisso dell'installazione e alla presenza del campo `id_customer`.
- Esclusione delle tabelle native conteggiate dalla procedura, del record `customer` e delle sessioni gestite separatamente. Le tabelle extra sono escluse soltanto se tutte le loro colonne sono gestite nativamente: una tabella con colonne sia native sia modulari resta nella diagnostica come parzialmente gestita.
- Per ogni tabella aggiuntiva, nome fisico e conteggio delle righe sorgenti; nessun contenuto dei dati modulari, attribuzione automatica al modulo o aggiornamento. Sono mostrate anche tabelle con zero righe sorgenti, affinché l'operatore conosca i collegamenti potenziali.
- Elenco dei moduli registrati a `actionMergeCustomers` nel negozio corrente, con nome tecnico, posizione, attivazione globale e presenza in `module_shop`. Non vengono istanziati i moduli per ottenerne il nome commerciale e non viene invocato il hook. Registrazione, attivazione e copertura dei dati sono concetti distinti: l'elenco non certifica la compatibilità.
- DTO `CustomerMergePreview` esteso con `getAdditionalTables()`, `getHookModules()` e `getValidationToken()`.

I sottostep 3.4–3.6 sono implementati e la verifica esecutiva 3.7 è stata completata dall'utente. Non sono state introdotte interfacce Back Office, route, trasferimenti o cancellazioni.

## Validità del piano

La costruzione dell'anteprima è condivisa nel servizio concreto `CustomerMergePreviewProvider`, richiamato dall'handler CQRS. La futura esecuzione potrà usare lo stesso servizio, senza richiamare un altro handler e senza duplicare le regole.

Il riferimento di validità è una rappresentazione compatta dello stato osservato: identità e stato dei due clienti, shop, dati nativi che determinano i conflitti, conteggi, identità/riferimenti tecnici e date disponibili delle relazioni native dirette e indirette, tabelle diagnostiche e moduli registrati. L'ordine di restituzione delle righe non influenza il confronto. Non vengono inclusi contenuti di tabelle modulari; per queste ultime sono osservati soltanto presenza e conteggio sorgente.

`assertUnchanged(query, expectedToken)` ricalcola l'anteprima, rifiuta riferimenti mancanti o differenti con `STALE_PREVIEW` e non accetta un piano bloccato dai conflitti nativi (`BLOCKED_PREVIEW`). Sono rilevati anche cambiamenti di identità delle relazioni a conteggio invariato e modifiche ai dati nativi usati per i conflitti.

**Limiti:** questo riferimento non è una conferma, un'autorizzazione, un token CSRF o una certificazione dei dati dei moduli. Non controlla ogni contenuto delle entità e non garantisce assenza di scritture concorrenti. Non introduce una scadenza temporale arbitraria: verifica lo stato osservabile, non il tempo trascorso. Modifiche al contenuto di righe modulari a conteggio invariato non sono certificate né rilevate da questo controllo.

Nello step 5 il riferimento atteso dovrà essere conservato dal server, associato alla corretta coppia cliente/dipendente/shop; non basta accettare dal browser un nuovo valore come se fosse quello già confermato. La struttura transazionale con rivalidazione è stata successivamente predisposta nel blocco 4.1–4.2 (documento 11); i trasferimenti non sono ancora implementati. Resta valido il rischio concorrente accettato in D06.

## Componenti

- `src/Adapter/Customer/Repository/CustomerMergeRepository.php`: diagnostica, registrazioni del hook e lettura dello stato delle relazioni native.
- `src/Adapter/Customer/CustomerMergePreviewProvider.php`: costruzione condivisa dell'anteprima e controllo di validità.
- `src/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandler.php`: delega al servizio condiviso.
- `src/Core/Domain/Customer/QueryResult/CustomerMergePreview.php`: nuovi campi diagnostici e riferimento di validità.
- `src/Core/Domain/Customer/Exception/CustomerMergeConstraintException.php`: codici `STALE_PREVIEW` e `BLOCKED_PREVIEW`.
- `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml`: registrazione del servizio e aggiornamento delle dipendenze.

La scansione richiede accesso ai metadati e ai conteggi delle tabelle interessate. Non garantisce di scoprire relazioni indirette, riferimenti chiamati diversamente o dati in altri database/sistemi. Le colonne aggiunte da moduli a una tabella nativa già esclusa non costituiscono una tabella residua: restano responsabilità del modulo. Valutare i tempi della scansione su installazioni con molte tabelle o riferimenti non indicizzati.

## Test e verifica dell'utente

Esteso `tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php` con casi per:

- isolamento del prefisso, esclusione delle tabelle native e rilevamento dei soli riferimenti `id_customer`;
- identificatori di tabella quotati, tabelle vuote e conteggi della sola sorgente;
- tabelle extra native, modulari o miste, senza diffusione dei contenuti modulari;
- registrazioni del hook nel negozio corrente, moduli inattivi/disabilitati e hook non ancora registrato;
- rivalidazione del piano invariato e ordine delle righe irrilevante;
- rifiuto dopo cambiamenti di identità, relazioni destinazione, prezzi, chiavi, conteggi diagnostici, attivazione moduli o direzione sorgente/destinazione;
- rifiuto di riferimenti mancanti e piani già bloccati, con evidenza del limite sui contenuti modulari non monitorati.

Aggiornato il test dei servizi per includere il provider. Il test di sola lettura usa `SET TRANSACTION READ ONLY` e rollback sulla connessione MySQL/MariaDB dedicata e verifica che le query dell'anteprima siano letture, incluse quelle dei metadati.

L'infrastruttura segue `tests/Integration/Adapter/Customer/Repository/CustomerRepositoryTest.php` per KernelTestCase e `tests/Integration/Adapter/Order/OrderCreationLockTest.php` per una connessione dedicata ottenuta dai parametri di `doctrine.dbal.default_connection`. Nessuna nuova dipendenza o configurazione di connessione. È richiesto il consueto ambiente di test PrestaShop inizializzato con MySQL/MariaDB; un backend diverso produce un errore, senza saltare silenziosamente la verifica.

Le fixture restano schemi ridotti delle relazioni necessarie a questi casi e vengono create con SchemaManager DBAL nello stesso database di test, con prefisso `merge_preview_test_`; una tabella diagnostica usa il nome `merge_preview_foreign_addon` per verificare l'esclusione degli altri prefissi. I test rifiutano di sovrascrivere tabelle già esistenti e rimuovono soltanto quelle effettivamente create dalla singola esecuzione. Sono necessari permessi di creazione, modifica e rimozione delle tabelle di test. Non usare il database di produzione. Questi casi non sostituiscono le verifiche end-to-end con schema e vincoli nativi previste negli step successivi.

**Nessun test, lint, formatter o analisi PHPStan eseguito dall'agente per questo blocco**, come richiesto dall'utente. Nessun utilizzo delle dipendenze di altri checkout. La verifica esecutiva è stata effettuata dall'utente, come riportato sotto.

Comandi da eseguire nell'ambiente del progetto con le sue dipendenze e il consueto bootstrap PrestaShop:

```shell
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/Customer/Query/GetCustomerMergePreviewTest.php
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php
```

Il 20 dicembre 2026 l'utente ha eseguito il comando d'integrazione su PHP 8.5.10/PHPUnit 10.5.63 con backend MySQL/MariaDB: **61 test superati, 2015 asserzioni**, durata 1 minuto e 54,752 secondi, memoria 208 MB. Lo step 3 e il sottostep 3.7 sono conclusi. Non è stato fornito un nuovo esito del comando unitario.

L'output segnala 1 deprecazione PHPUnit, 2 deprecazioni dirette, 549 indirette e 6 di altro tipo. L'origine non è ancora stata classificata: non attribuirle al nuovo codice o alle dipendenze senza il dettaglio. Restano da verificare nella revisione finale; non risultano errori o fallimenti dei test. I precedenti esiti SQLite del documento 09 sono storici e non validano questa versione dei test.
