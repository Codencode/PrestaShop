// TODO <cnc> ========== ACCORPAMENTO UTENTI ========== DA ELIMINARE ALLA FINE =====

# Architettura tecnica e componenti coinvolti

Direttiva successiva concordata: [07 - Semplicità e conformità](07-principi-di-semplicita-e-conformita.md). Preferire la struttura concreta minima; servizi per categoria solo se necessari. Il hook riceve soltanto i due ID, senza rapporto dei partecipanti. D07 esclude un registro dedicato e nuove tabelle per il tracciamento: usare il logger nativo.

## Componenti

La procedura separa interfaccia, regole e persistenza tramite CQRS e iniezione delle dipendenze.

| Componente | Collocazione | Responsabilità |
|---|---|---|
| `GetCustomerMergeCandidate` e `GetCustomerMergePreview` | `src/Core/Domain/Customer/Query/` | Leggere il candidato e descrivere trasferimenti, conflitti e dati dei moduli senza scritture |
| `MergeCustomersCommand` | `src/Core/Domain/Customer/Command/` | ID di sorgente, destinazione e operatore, negozio e token dell'anteprima conservata in sessione |
| Interfacce handler ed eccezioni dedicate | `src/Core/Domain/Customer/` | Contratti e fallimenti distinguibili dall'interfaccia |
| Handler concreti | `src/Adapter/Customer/QueryHandler/` e `CommandHandler/` | Orchestrare anteprima ed esecuzione |
| `CustomerMergePreviewProvider` e `CustomerMergeValidator` | `src/Adapter/Customer/` | Regole condivise tra anteprima ed esecuzione, conflitti e piano di trasferimento |
| `CustomerMergeRepository` | `src/Adapter/Customer/Repository/` | Lettura, aggiornamento e conteggi tramite DBAL |

L'anteprima e l'esecuzione devono condividere le stesse regole. L'handler di comando rivalida il piano; non richiama l'handler della query e non si fida di conteggi o opzioni provenienti dal browser.

Riferimenti esistenti:

- `src/Core/Domain/Customer/Query/SearchCustomers.php` e `src/Adapter/Customer/QueryHandler/SearchCustomersHandler.php`: query e `#[AsQueryHandler]`.
- `src/Adapter/Customer/CommandHandler/TransformGuestToCustomerHandler.php`: `#[AsCommandHandler]` e contratto del dominio.
- `src/Adapter/Customer/Repository/CustomerRepository.php`: accesso al cliente e controllo di esistenza; per i nuovi trasferimenti preferire repository DBAL senza introdurre nuovi ObjectModel.
- `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml`: registrazione dei servizi cliente.
- `.ai/Component/CQRS/CONTEXT.md`: convenzioni del checkout esaminato.

## Interfaccia e servizi

- Aggiungere il pulsante in `CustomerController::getCustomerViewToolbarButtons()`.
- Prevedere azioni dedicate o un controller dedicato sotto `src/PrestaShopBundle/Controller/Admin/Sell/Customer/`; mantenere sottile il controller.
- Definire le route nel file `src/PrestaShopBundle/Resources/config/routing/admin/sell/customer/customers.yml`.
- Per le nuove route native utilizzare `_parent: admin_customers_index`, con permessi espliciti su `AdminCustomers`; non inventare collegamenti legacy. Pattern `_parent` già presente in `src/PrestaShopBundle/Resources/config/routing/admin/sell/business_entity/customer_b2b.yml`.
- I form operativi si trovano nei template `src/PrestaShopBundle/Resources/views/Admin/Sell/Customer/Merge/`. L'anteprima e l'esecuzione usano POST con token CSRF distinti. La scheda cliente rimanda a `CustomerMergeController`.
- La ricerca AJAX riusa il dominio di ricerca clienti e restituisce un frammento Twig. Lo script è incluso nel template di selezione e usa i pulsanti HTML dei risultati.
- Utilizzare traduzioni e messaggi d'errore del Back Office. Non aggiungere azioni all'elenco o modifiche alla definizione della griglia clienti.

## Sicurezza e validazione

Controllare lettura e modifica dei due clienti, autorizzazione alla dismissione della sorgente, accesso a tutti i negozi coinvolti, CSRF e restrizione demo. Validare ID diversi, account esistenti e non eliminati, perimetro compatibile e conferme obbligatorie.

Riferimenti: attributi `AdminSecurity` e `DemoRestricted` già utilizzati in `CustomerController.php`; `src/Core/Domain/Shop/ValueObject/ShopConstraint.php` per lo scope esplicito.

## Sequenza transazionale

1. Verificare permessi e conferme in Back Office. Acquisire i lock dei due clienti in ordine di ID e rivalidare account, negozio, anteprima e conflitti nella transazione.
2. Trasferire le categorie native sulla stessa connessione DBAL, preservando gli ID delle entità collegate.
3. Invocare `actionMergeCustomers` con i soli `sourceCustomerId` e `targetCustomerId` secondo il documento 04, mentre la sorgente è ancora leggibile. Ogni modulo gestisce i propri dati; nessun rapporto o ritorno obbligatorio.
4. Verificare le relazioni native trasferite, gestire le eccezioni propagate alla procedura ed eliminare le sessioni e il record `customer` sorgente nella medesima transazione. Non certificare il completamento dei dati modulari.
5. Eseguire il commit, invalidare di nuovo le cache e tracciare il successo nel logger nativo. Un errore di cache o logging dopo il commit è segnalato come errore successivo al trasferimento già confermato.

Limite concordato: transazione, eventuali lock interni alla procedura e rivalidazione finale non coordinano checkout, pagamenti o callback. Non modificare tali flussi e non aggiungere rilevamento/blocco automatico delle operazioni in corso. Richiedere la conferma obbligatoria del rischio descritta nel documento 01; non presentare la procedura come protetta da tutte le scritture concorrenti.

Proteggere dai doppi invii tramite validazione e lock interni: una sorgente già eliminata non deve essere elaborata nuovamente. Senza archivio dedicato non promettere la ricostruzione automatica dell'esito dopo una risposta persa. Registrare dipendente, data, shop e ID coinvolti tramite `prestashop.adapter.legacy.logger`, senza anagrafica o chiavi. Il log segue le impostazioni esistenti, non è uno stato transazionale e non va usato per dedurre che un'operazione sia già stata eseguita.

Pattern esistente: `src/PrestaShopBundle/Service/Database/TransactionManager.php`, che implementa `src/Core/Repository/TransactionManagerInterface.php` tramite EntityManager. Il suo impiego richiede di verificare che tutti i repository partecipino alla stessa connessione. Le scritture legacy dei moduli non sono automaticamente incluse.

## Dismissione della sorgente

Il trasferimento non fonde i campi dei due record `customer`: in B → A, A resta invariato e tutti i campi del record B, comprese note e consensi, vengono eliminati con il record. Nessuna copia, concatenazione o compilazione automatica dei campi di A.

Decisione concordata: dopo il trasferimento riuscito eliminare fisicamente il record `customer` sorgente e le sue sessioni. Credenziali e token presenti nel record sorgente vengono eliminati con esso, senza copiarli sulla destinazione. Trasferire prima tutte le relazioni native previste e far eseguire `actionMergeCustomers` mentre il record sorgente è ancora leggibile. Una relazione nativa da trasferire rimasta sulla sorgente deve bloccare la cancellazione. Il registro può conservare gli ID di provenienza, senza richiedere la permanenza del record cliente e senza duplicarne l'anagrafica.

Non riutilizzare indiscriminatamente il normale comando di cancellazione:

- `src/Adapter/Customer/CommandHandler/DeleteCustomerHandler.php` disabilita regole personali prima della cancellazione, anche logica.
- `classes/Customer.php`, metodo `delete()`, elimina indirizzi in determinate condizioni, gruppi, messaggi, prezzi specifici, carrelli non ordinati, conversazioni e regole personali.

Questi effetti sono incompatibili con un trasferimento che deve preservare i dati.

## Multistore

Regole concordate per la prima versione, obbligatorie nell'anteprima e nell'handler di esecuzione:

- contesto Back Office di negozio singolo;
- `id_shop` sorgente uguale a `id_shop` destinazione e al negozio corrente;
- condivisione clienti disattivata nel gruppo del negozio, indipendentemente dalla condivisione ordini;
- assenza di relazioni dei due clienti riferite ad altri negozi, comprese quelle indirette verificabili tramite ordini, carrelli o altre entità associate.

Il solo confronto di `id_shop` non basta: clienti condivisi possono avere ordini separati in negozi differenti. Bloccare questa configurazione anche se non risultano ancora ordini fuori shop. Bloccare inoltre dati fuori shop residui da configurazioni precedenti o integrazioni; non ignorarli limitando gli aggiornamenti al negozio corrente.

Non cambiare `id_shop` delle entità e non trasferire account fra negozi. Il supporto ai clienti condivisi è fuori perimetro. I dati dei moduli non verificabili dal core restano soggetti al contratto del hook e alla conferma obbligatoria di compatibilità.

Riferimenti: restrizioni `Shop::SHARE_CUSTOMER` in `classes/Customer.php`, `ShopConstraint.php` e `.ai/MULTISTORE.md`.
