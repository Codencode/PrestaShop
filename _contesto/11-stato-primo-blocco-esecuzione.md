// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Stato del primo blocco di esecuzione: 4.1–4.2

## Predisposto nel codice

- Comando `MergeCustomersCommand`: ID sorgente, ID destinazione, `ShopConstraint` esplicito e riferimento dell'anteprima attesa. Gli ID sono validati dai Value Object esistenti. Il riferimento atteso dovrà provenire dall'anteprima conservata dal server, non da una sostituzione arbitraria del browser.
- Handler `MergeCustomersHandler` con `AsCommandHandler`, interfaccia di dominio e servizi YAML. Riusa repository, validatore e provider dell'anteprima senza richiamare altri handler o introdurre nuove astrazioni.
- Transazione DBAL autonoma con `Connection::transactional()`. Una transazione già attiva è rifiutata, senza committarla o annullarla: potrebbe avere una fotografia di lettura precedente o una durata diversa da quella dell'operazione.
- `CustomerMergeRepository::lockCustomers()` acquisisce lock `FOR UPDATE` sulle due righe cliente, sempre in ordine numerico crescente, prima delle letture di rivalidazione. Richiede una transazione attiva e segnala un cliente non più esistente. Query costruite con QueryBuilder DBAL, senza SQL assemblato.
- Rivalidazione dell'anteprima nella stessa transazione e sulla stessa connessione: direzione, stato account, shop, condivisione clienti, relazioni fuori shop, conflitti e riferimento di validità.
- `CannotMergeCustomerException` distingue comando ancora non implementato, transazione esterna già presente e lock richiesto fuori transazione. Eccezioni e rollback sono gestiti dai normali meccanismi DBAL.

**Stato deliberatamente incompleto:** dopo la rivalidazione il comando solleva `NOT_IMPLEMENTED`. La transazione viene annullata; non vengono trasferiti dati, eliminati clienti/sessioni, invocati hook o registrati successi. Il blocco impedisce che una chiamata al comando produca un falso successo prima di implementare i sottostep 4.3–4.7. Nessuna route o azione Back Office è stata aggiunta.

## Pattern e limiti

Riferimenti esistenti: `src/Adapter/Customer/CommandHandler/DeleteCustomerHandler.php` per attributo/interfaccia CQRS; `src/Core/ExtraProperty/Definition/ExtraPropertyDefinitionRepository.php` per `Connection::transactional()`; `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml` per i servizi. Le API `QueryBuilder::forUpdate()` e `Connection::transactional()` sono presenti nella dipendenza DBAL di questo checkout. Nessun nuovo strumento, dipendenza o infrastruttura di lock.

I lock sulle righe cliente coordinano gli accorpamenti che coinvolgono uno stesso cliente; non rappresentano un blocco generale delle scritture nelle sue relazioni. Non vengono modificati checkout, pagamenti o callback, né verificati pagamenti in corso. Resta il rischio concorrente già accettato in D06. La transazione non garantisce rollback di dati esterni o scritture di moduli su connessioni differenti.

Non viene modificato il livello di isolamento della connessione e non vengono ritentati automaticamente deadlock o timeout. La protezione completa dai doppi invii, i trasferimenti, la cancellazione, il hook e il logger restano nei sottostep successivi. La rivalidazione dovrà restare immediatamente prima delle scritture quando saranno introdotte.

## Test e verifica dell'utente

- Nuovo `tests/Unit/Core/Domain/Customer/Command/MergeCustomersCommandTest.php`: validità degli ID e conservazione della direzione, dello shop e del riferimento atteso.
- Esteso `tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php`, riutilizzando le fixture già esistenti: registrazione/autoconfigurazione del comando, quattro combinazioni guest/registrato, nessun falso successo o modifica dei dati, selezioni invalide, stato account e condivisione cambiati, anteprima obsoleta/bloccata/mancante, cliente scomparso, transazione esterna preservata, ordine dei lock, rilascio dopo rollback e concorrenza fra due connessioni.
- Le fixture MySQL/MariaDB usano InnoDB; `customer` ha una chiave primaria su `id_customer` per verificare i lock sulle righe effettivamente selezionate. Il test di concorrenza imposta un timeout di attesa di un secondo soltanto sulla seconda connessione dedicata e verifica anche che un terzo cliente resti modificabile.

Comandi dalla root, nel consueto ambiente di test PrestaShop inizializzato:

```shell
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/Customer/Command/MergeCustomersCommandTest.php
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php
```

Nessun test, lint, formatter o PHPStan eseguito dall'agente. I 61 test e le 2015 asserzioni del documento 10 riguardano il blocco precedente.

Il 20 dicembre 2026 l'utente ha eseguito entrambi i comandi con PHPUnit 10.5.63; per l'integrazione l'output conferma PHP 8.5.10:

- Unitari: **5 test superati, 12 asserzioni**, durata 0,072 secondi, memoria 12 MB; 1 deprecazione PHPUnit.
- Integrazione MySQL/MariaDB: **84 test superati, 2751 asserzioni**, durata 1 minuto e 57,755 secondi, memoria 208 MB; 1 deprecazione PHPUnit, 618 avvisi indiretti e 6 di altro tipo.

Nessun errore o fallimento dei test segnalato. L'origine delle deprecazioni resta da classificare senza attribuzioni non verificate. I sottostep 4.1–4.2 sono conclusi; lo step 4 resta aperto per i sottostep 4.3–4.8. Questi esiti verificano la struttura transazionale predisposta, non un trasferimento completo ancora da implementare.
