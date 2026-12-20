// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Stato del secondo blocco di esecuzione: 4.3–4.5

> Stato storico del blocco precedente: il collegamento definitivo di hook/cancellazione e gli sviluppi successivi sono descritti nel documento 13.

## Trasferimento nativo predisposto

`CustomerMergeValidator::getTransferPlan()` prepara le azioni sulle collisioni già validate: associazioni di gruppo comuni, ID dei prezzi duplicati, profilo B2B duplicato e righe extra identificate dalle dimensioni della chiave primaria. Riusa i confronti del validatore; non introduce confronti commerciali nel repository.

`CustomerMergeRepository::transferNativeData()` esegue le scritture tramite QueryBuilder DBAL, sulla connessione e nella transazione già attive:

- Elimina soltanto i duplicati approvati di gruppi, prezzi specifici e B2B, conservando i record destinazione. Per B2B elimina le associazioni sorgenti duplicate prima del profilo duplicato; un profilo presente soltanto sulla sorgente conserva invece ID e associazioni.
- Aggiorna `id_customer` nelle tabelle native esplicite: indirizzi, carrelli, ordini, regole personali, gruppi, conversazioni, messaggi, guest, resi, note di credito, prezzi specifici e profilo B2B. Le relazioni indirette rimangono collegate attraverso gli ID conservati.
- Aggiorna `secure_key` dei soli ordini/carrelli trasferiti alla chiave destinazione. Non modifica il record `customer` destinazione o le entità che già gli appartengono; non ricalcola importi, quantità, date o stati.
- Per extra properties interamente native, trasferisce la riga o elimina soltanto il duplicato identico, secondo tutte le dimensioni della chiave primaria. Null espliciti e valori rimangono invariati.
- Per tabelle extra miste, crea soltanto i valori nativi sulla destinazione quando la riga manca. Non copia né sovrascrive colonne modulari e conserva la riga sorgente per il hook: il modulo deve riconciliare i propri dati e la riga residua. Una tabella con colonne modulari obbligatorie senza default potrebbe impedire l'inserimento: l'errore causa rollback, senza inventare valori. Le tabelle sconosciute restano immutate.

Le tabelle native interessate dalle scritture devono essere InnoDB. Il controllo avviene prima delle scritture; tabelle non transazionali sono rifiutate con `NON_TRANSACTIONAL_TABLE`, perché il solo involucro transazionale non garantirebbe il rollback.

## Eliminazione e integrazione progressiva

`CustomerMergeRepository::deleteSourceCustomer()` controlla che non restino relazioni native dirette o extra interamente native, poi elimina soltanto sessioni e record `customer` sorgenti. Non usa `Customer::delete()` né il comando di cancellazione ordinaria. Un residuo nativo produce `SOURCE_HAS_NATIVE_RELATIONS`; la transazione deve annullare tutta l'operazione. Le righe miste restano responsabilità del modulo e visibili nella diagnostica.

Il handler ora effettua i trasferimenti dopo lock e rivalidazione, ma termina ancora con `NOT_IMPLEMENTED` e rollback: manca il hook da collocare prima dell'eliminazione sorgente. Non viene quindi reso disponibile un accorpamento che possa saltare i moduli. Il metodo di eliminazione è predisposto e verificabile separatamente nella transazione nativa; il suo collegamento definitivo al handler avverrà con il hook nel sottostep 4.7. Logger e cache rimangono in 4.6. Nessuna route o interfaccia Back Office aggiunta.

Riferimenti: `install-dev/data/db_structure.sql` per tabelle e unicità; `src/Core/ExtraProperty/Schema/ExtraPropertySchemaManager.php` per lo schema extra e le dimensioni; `src/Adapter/Customer/CustomerMergePreviewProvider.php` per la rivalidazione; repository, validatore e handler del dominio Customer già introdotti nei blocchi precedenti.

## Test e stato di verifica

Esteso `tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php` con trasferimento nativo completo, quattro combinazioni guest/registrato, destinazione invariata, eliminazione delle sole sessioni sorgenti, conservazione dei record diretti e indiretti, chiavi, gruppi, prezzi, B2B, proprietà extra native/miste, esclusione delle tabelle modulari, controllo InnoDB, residui nativi e rollback dopo eliminazione.

Le fixture restano MySQL/MariaDB con SchemaManager e prefissi dedicati già usati. Aggiunti campi nativi necessari alle verifiche e vincoli di unicità per gruppi, prezzi e B2B coerenti con lo schema core. Non vengono installate dipendenze né usati altri checkout o SQLite.

L'utente ha autorizzato l'esecuzione diretta dei test per questo blocco, chiedendo di fermarsi in caso di problemi. Il 20 dicembre 2026 l'agente ha eseguito nel checkout corrente, con PHP 8.5.10/PHPUnit 10.5.63:

```shell
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Unit/phpunit.xml --filter 'GetCustomerMergePreviewTest|MergeCustomersCommandTest' tests/Unit/Core/Domain/Customer
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Integration/phpunit.xml --stop-on-error --stop-on-failure tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php
```

- Unitari mirati: **10 test superati, 23 asserzioni**, durata 0,097 secondi, memoria 12 MB; 14 deprecazioni PHPUnit. Il comando scopre anche gli altri test della directory prima del filtro: non attribuire gli avvisi ai soli due test selezionati senza il dettaglio.
- Integrazione MySQL/MariaDB: **102 test superati, 3324 asserzioni**, durata 2 minuti e 6,307 secondi, memoria 40 MB; 1 deprecazione PHPUnit, **3897 deprecazioni dirette**, 408 indirette e 310 di altro tipo.

Entrambi i comandi sono terminati con codice 0, senza errori o fallimenti. L'aumento delle deprecazioni rispetto all'ultimo esito dell'utente richiede classificazione; la causa non è ancora stata verificata. In applicazione della richiesta di arresto, l'agente si è fermato senza eseguire ulteriori test, analisi o correzioni. I sottostep 4.3–4.5 restano aperti in attesa di chiarire questi avvisi e di completare la revisione del blocco. Nessun commit creato e comando di accorpamento ancora bloccato come descritto sopra.

## Successiva analisi e correzione delle deprecazioni

L'utente ha successivamente autorizzato l'analisi e la correzione degli avvisi. Un'esecuzione mirata con il rapporto dettagliato del bridge Symfony ha identificato due cause dirette nelle fixture: colonne stringa prive di lunghezza esplicita e connessioni DBAL dedicate senza schema manager factory configurata. Non erano errori nelle query di trasferimento: la ripetizione del setup per ogni test moltiplicava gli avvisi.

Correzioni limitate al test d'integrazione:

- Lunghezza `255` esplicita per le colonne stringa delle fixture, mantenendo lo schema già utilizzato.
- `DefaultSchemaManagerFactory` configurata sulle connessioni dedicate; la seconda connessione per il test dei lock riusa una copia della configurazione della prima.
- Rimozione del ricorso diretto a `DebugStack` e `setSQLLogger()` nei nostri test. La raccolta delle query usa `DebugDataHolder` e middleware Symfony/Doctrine, seguendo `tests/Integration/PrestaShopBundle/Form/Admin/Type/B2bRoleChoiceTypeTest.php`. Il controllo di sola lettura verifica anche che siano state raccolte query.

Nessuna nuova dipendenza, modifica ai file vendor o migrazione delle configurazioni XML generali. L'avviso PHPUnit è stato identificato: `tests/Unit/phpunit.xml` e `tests/Integration/phpunit.xml` usano uno schema XML deprecato per PHPUnit 10. Gli avvisi indiretti e di altro tipo osservati nel rapporto dettagliato provengono dal kernel di test e dai servizi Symfony/Doctrine già esistenti: factory della connessione del kernel, subscriber del bridge e logger DBAL generati nel container. Rimangono visibili e non sono stati soppressi.

Verifiche finali nel checkout corrente, PHP 8.5.10/PHPUnit 10.5.63:

- `MergeCustomersCommandTest.php`: **5 test superati, 12 asserzioni**.
- `GetCustomerMergePreviewTest.php`: **5 test superati, 11 asserzioni**. I due file sono stati eseguiti separatamente, senza scoprire gli altri test della directory: in ciascuna esecuzione resta soltanto l'avviso PHPUnit sullo schema XML.
- Tre casi mirati su trasferimento, sola lettura e lock: **3 test superati, 230 asserzioni**, nessuna deprecazione diretta.
- Intero `GetCustomerMergePreviewHandlerTest.php`: **102 test superati, 3325 asserzioni**, durata 1 minuto e 54,636 secondi, memoria 40 MB, codice di uscita 0. **Zero deprecazioni dirette**; restano 1 avviso PHPUnit sullo schema XML, 408 indiretti e 310 di altro tipo dal bootstrap/kernel.

I sottostep 4.3–4.4 sono verificati. Il metodo nativo di 4.5 è implementato e testato, ma il sottostep resta aperto per collegarlo definitivamente al handler dopo il hook in 4.7. Il comando resta intenzionalmente bloccato con rollback fino a tale integrazione. Nessun commit creato dall'agente.
