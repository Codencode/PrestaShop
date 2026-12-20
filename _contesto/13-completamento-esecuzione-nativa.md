// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Completamento dell'esecuzione nativa: 4.5–4.8

## Flusso del comando

`MergeCustomersHandler` ora esegue il percorso completo, senza il precedente blocco temporaneo `NOT_IMPLEMENTED`:

1. Valida selezione e corrispondenza fra `ShopConstraint` del comando e contesto negozio singolo corrente, tramite `ShopContext`. Questa corrispondenza è necessaria anche per il dispatcher dei moduli, che usa il contesto PrestaShop corrente.
2. Rifiuta una transazione esterna già aperta, avvia la propria transazione DBAL e acquisisce i lock dei due clienti in ordine di ID.
3. Rivalida l'anteprima attesa e trasferisce i dati nativi secondo il piano approvato.
4. Invalida le cache legacy interessate e chiama `actionMergeCustomers` una volta, con i soli parametri specifici `sourceCustomerId` e `targetCustomerId`. Non interpreta il ritorno.
5. Controlla i residui nativi ed elimina fisicamente sorgente e sessioni con il metodo dedicato. Il hook può ancora leggere il cliente sorgente, ma le relazioni native sono già trasferite.
6. Esegue il commit, invalida nuovamente le cache e scrive l'evento tramite `prestashop.adapter.legacy.logger`.

Il comando accetta ora anche un `employeeId` intero obbligatorio, esposto come `EmployeeId`, per attribuire il log al dipendente che ha richiesto l'operazione. Il futuro controller deve ricavarlo dal dipendente autenticato, non da un campo manipolabile del form. Questo parametro non viene aggiunto al hook. Il payload del dispatcher rimane quello concordato; il normale `HookEvent` aggiunge automaticamente i metadati di contesto del framework, come `_ps_version`.

Il vecchio codice di eccezione `NOT_IMPLEMENTED` è stato rimosso. `SHOP_CONTEXT_MISMATCH` distingue un contesto corrente diverso da quello esplicito del comando. Permessi, CSRF, conferme e custodia server del riferimento di anteprima restano nello step 5: nessuna route o pulsante ancora disponibili.

## Logger, cache ed errori

Il messaggio del log contiene solo ID sorgente, ID destinazione e shop; il contesto contiene dipendente, tipo oggetto `Customer` e ID destinazione. Data e persistenza seguono `LegacyLogger` e `PrestaShopLogger::addLog()`, compreso il livello minimo configurato. Non vengono registrati nome, e-mail, chiavi o contenuti dei record e non viene creata una nuova tabella. Non usare il log per attestare l'esito di una richiesta successiva.

`CustomerMergeCacheClearer` è un servizio concreto che usa `CacheManager` e le funzioni native di invalidazione: cache cliente/indirizzi, ObjectModel delle entità riassegnate, inizializzazione indirizzi, carrelli, regole e prezzi. Le invalidazioni avvengono prima del hook e dopo commit/rollback. Non vengono cancellate cache Symfony, template o file. Le istanze già mantenute in variabili dei moduli non vengono trasformate o ricaricate automaticamente.

Un errore prima del commit provoca rollback. La pulizia delle cache dopo rollback non deve nascondere l'errore originale; non viene scritto un evento di successo. Dopo il commit, cache e logger vengono entrambi tentati: un loro errore produce `CustomerMergePostCommitException`, che indica esplicitamente che l'accorpamento è già avvenuto. Il controller dovrà presentare questo caso come operazione eseguita con problema successivo, senza promettere rollback o proporre una ripetizione del trasferimento.

I lock e la scomparsa della sorgente impediscono di rieseguire con successo lo stesso comando: la seconda chiamata trova il cliente mancante prima di trasferire dati, invocare hook o registrare un altro successo. Nessun registro persistente o recupero garantito dopo risposta persa. Non vengono bloccati checkout, pagamenti o callback, secondo D06.

## Hook e limiti dei moduli

È usato `HookDispatcherInterface`, con la normale implementazione PrestaShop. Restano valide le eccezioni che il dispatcher legacy può intercettare in produzione e i limiti di dati non transazionali, connessioni differenti, effetti remoti o DDL eseguiti dai moduli. Il core non certifica il completamento modulare e non introduce un protocollo di ritorno.

La registrazione nel catalogo delle nuove installazioni e nel percorso di aggiornamento resta in 5.1. I test di questo blocco usano il dispatcher reale con listener di prova e, per simulare errori propagati, il suo contratto iniettato. Non sostituiscono il modulo installabile previsto in 6.11 né la verifica della registrazione e del dispatch legacy ai moduli prevista negli step 5–6.

## Riferimenti e verifica

- `src/Adapter/Customer/CommandHandler/MergeCustomersHandler.php`: orchestrazione, dispatch e gestione dell'esito.
- `src/Adapter/Customer/CustomerMergeCacheClearer.php`: adattamento delle cache legacy; pattern esistenti in `src/Adapter/CacheManager.php`, `classes/Customer.php`, `classes/SpecificPrice.php` e `src/Adapter/Order/OrderAmountUpdater.php`.
- `src/Core/Domain/Customer/Command/MergeCustomersCommand.php`: dati del comando e dipendente, con Value Object esistente del dominio Employee.
- `src/Core/Domain/Customer/Exception/CustomerMergePostCommitException.php`: problema successivo a commit riuscito.
- `src/Adapter/Customer/Validate/CustomerMergeValidator.php`: corrispondenza del contesto shop; `src/Core/Context/ShopContext.php` è il servizio già presente nel core.
- `src/Adapter/Hook/HookDispatcher.php`, `src/Adapter/LegacyHookSubscriber.php` e `src/Adapter/LegacyLogger.php`: comportamento nativo mantenuto.
- `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml`: dipendenze esplicite dei servizi.

Test aggiornati e aggiunti in `tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php` e `tests/Unit/Core/Domain/Customer/Command/MergeCustomersCommandTest.php`: flusso completo, hook prima della cancellazione, log dopo commit con dati minimi, quattro combinazioni di account, rollback anche delle scritture modulari sulla stessa connessione, dati misti riconciliati dal hook, conflitti, residui nativi, doppio invio, contesto shop, cache e problemi prima/dopo commit.

Esecuzione diretta inizialmente autorizzata dall'utente, esclusivamente con le dipendenze del checkout e MySQL/MariaDB. Nessun uso di SQLite o installazione di dipendenze.

## Esiti del 20 dicembre 2026 e arresto richiesto

Ambiente PHP 8.5.10/PHPUnit 10.5.63:

- Comando: **6 test unitari superati, 14 asserzioni**, durata 0,052 secondi, memoria 12 MB.
- Query: **5 test unitari superati, 11 asserzioni**, durata 0,038 secondi, memoria 12 MB.
- Integrazione mirata di servizi, hook/log, rollback e contesto shop: **7 test superati, 241 asserzioni**, durata 54,133 secondi, memoria 208 MB. Nessuna deprecazione diretta; 1 avviso PHPUnit sullo schema XML generale, 387 indiretti e 6 di altro tipo.

La prima esecuzione dell'intera suite è stata interrotta manualmente su nuova richiesta dell'utente, che preferisce eseguirla personalmente se richiede tempo. Il codice di uscita 1 di quella esecuzione è conseguenza dell'interruzione, non un errore PHPUnit diagnosticato. Dopo l'arresto sono state individuate e rimosse esclusivamente le 7 tabelle `merge_preview_test_*` rimaste durante il setup interrotto; verifica finale: nessuna fixture residua.

L'agente non deve proseguire automaticamente con altre esecuzioni. Comando da far eseguire all'utente dalla root, nell'ambiente MySQL/MariaDB di test inizializzato:

```shell
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Integration/phpunit.xml --stop-on-error --stop-on-failure tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php
```

## Verifica completa dell'utente e chiusura dello step 4

L'utente ha segnalato in CI `deadCode.unreachable` nel test di rollback: il `self::fail()` successivo a una callback che lancia sempre un'eccezione non era raggiungibile. Il test è stato corretto con `expectException()`/`expectExceptionMessage()` e controlli di rollback nel `finally`, senza cambiare il codice applicativo. PHPStan non è stato rieseguito dall'agente: esito CI da riconfermare.

Il 20 dicembre 2026 l'utente ha poi eseguito il comando completo riportato sopra con PHP 8.5.10/PHPUnit 10.5.63: **115 test superati, 3762 asserzioni**, durata 2 minuti e 16,053 secondi, memoria 44 MB. Nessun errore o fallimento dei test e nessuna deprecazione diretta segnalati. Rimangono 1 avviso PHPUnit sullo schema XML generale, 460 indiretti e 349 di altro tipo; non sono stati nascosti e non equivalgono a un fallimento dei test.

I sottostep 4.5–4.8 e lo step 4 sono conclusi sul piano funzionale e dei test eseguiti. Restano nello step 5 la registrazione del hook, l'interfaccia e i controlli del flusso Back Office; restano nello step 6 le verifiche trasversali e il modulo installabile di prova. L'agente non ha creato commit.
