// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Step 1: regole funzionali approvate

## Stato delle decisioni

Applicare la [direttiva di semplicità e conformità](07-principi-di-semplicita-e-conformita.md): privilegiare regole fisse e blocco dei conflitti ambigui. Le decisioni approvate non richiedono automaticamente nuovi sottosistemi.

Questo documento raccoglie le regole funzionali concordate. Le checkbox delle decisioni indicano approvazioni, non attività implementate. Tutte le decisioni D01–D07 sono approvate; i criteri di accettazione restano da verificare durante l'implementazione.

Già concordato:

- [x] Accesso esclusivamente tramite pulsante nella scheda cliente.
- [x] Due account guest o registrati, anche con e-mail differenti.
- [x] Stesso `id_shop` per sorgente, destinazione e contesto Back Office singolo.
- [x] Blocco se il gruppo condivide i clienti, anche con ordini separati o assenti.
- [x] Blocco in presenza di relazioni fuori shop di uno dei due account; distinguere dati globali legittimi da riferimenti ad altri negozi.
- [x] Prevedere `actionMergeCustomers` e la conferma obbligatoria di compatibilità dei moduli.

Le regole D01–D07 sono approvate. D04 segue la regola semplice dei duplicati identici e dei conflitti bloccanti; D07 usa soltanto il logger nativo, senza nuove tabelle.

## Decisioni approvate

- [x] **D01 — Eliminare fisicamente il cliente sorgente e le sue sessioni dopo il trasferimento.**

  Decisione concordata: trasferire indirizzi, ordini, carrelli, messaggi e tutte le altre relazioni previste; poi eliminare fisicamente il record `customer` sorgente e le sessioni collegate nella stessa transazione. Non trasferire credenziali e non effettuare login automatici sulla destinazione. Il vecchio ID non identifica più un cliente esistente. Conservare nel registro solo la provenienza necessaria, senza mantenere un record cliente eliminato logicamente.

  Non invocare la normale cancellazione cliente: `classes/Customer.php::delete()` elimina relazioni e `src/Adapter/Customer/CommandHandler/DeleteCustomerHandler.php` può disabilitare regole personali. Il hook deve poter leggere la sorgente prima della cancellazione. Bloccare la cancellazione se restano relazioni native che avrebbero dovuto essere trasferite. Eventuali righe associative obsolete o duplicati si gestiscono secondo le regole della relativa categoria, preservandone il contenuto utile sulla destinazione.

- [x] **D02 — Eliminare tutti i campi del record customer sorgente senza copiarli sulla destinazione.**

  Decisione concordata: se B viene assorbito in A, trasferire i dati collegati da B ad A, poi eliminare l'intero record `customer` B. Credenziali, nome, cognome, e-mail, newsletter, opt-in, note e tutti gli altri suoi campi vengono persi; non copiarli, concatenarli o usarli per riempire campi vuoti di A. Il record `customer` A resta invariato, inclusi tipo guest/registrato, stato e consensi.

  Distinguere `customer.note`, da eliminare con B, dalle entità collegate quali conversazioni, messaggi e note di credito, da trasferire. Le sole chiavi di carrelli e ordini trasferiti seguono la regola specifica D05; la chiave di A non cambia. Riferimenti: `classes/Customer.php` e inventario in `03-dati-nativi-e-regole-di-accorpamento.md`.

- [x] **D03 — Trasferire integralmente le entità aggiornando solo appartenenza e riferimenti tecnici necessari.**

  Decisione concordata: trasferire interamente indirizzi, ordini, resi, note di credito, carrelli, conversazioni, messaggi e collegamenti statistici. Aggiornare `id_customer` dove presente e i soli riferimenti tecnici necessari, incluse le `secure_key` previste da D05. Mantenere ID, contenuti, importi, stati, date e relazioni interne; le entità collegate indirettamente restano associate attraverso gli ID conservati. Conservare indirizzi storici/eliminati e documenti collegati. Non unire prodotti di carrelli distinti, deduplicare indirizzi o sostituire automaticamente il carrello corrente della destinazione. Nessuna e-mail di benvenuto o conversione account implicita. Le collisioni delle categorie commerciali seguono D04.

  Mantenere l'e-mail storica delle conversazioni; verificare il comportamento delle risposte future, senza riscrivere automaticamente i mittenti. Riferimenti: `install-dev/data/db_structure.sql`, `classes/order/Order.php`, `classes/Cart.php` e `controllers/front/OrderDetailController.php`.

- [x] **D04 — Eliminare solo duplicati identici e bloccare i conflitti con valori diversi.**

  Applicare la deduplicazione soltanto alle collisioni delle associazioni o delle chiavi univoche, non a record autonomi simili come due indirizzi. Mantenere il dato destinazione ed eliminare il duplicato sorgente solo se non comporta perdita di valori o relazioni dipendenti. L'uguaglianza si valuta dopo il cambio del cliente e dei riferimenti tecnici necessari; ID tecnici diversi da soli non autorizzano a considerare identiche due entità con contenuti o dipendenze diversi. In caso di confronto ambiguo, bloccare e richiedere sistemazione preventiva. Nessun editor per risolvere i conflitti nella prima versione.

  | Categoria | Applicazione della regola approvata |
  |---|---|
  | Gruppi | Trasferire le associazioni e tenere una sola riga per lo stesso gruppo. Il predefinito in `customer` destinazione resta invariato. Non inventare incompatibilità basate sui gruppi guest/cliente, che il core consente di assegnare; applicare soltanto vincoli nativi effettivi. Mostrare in anteprima le nuove appartenenze e i relativi effetti. |
  | Coupon personali | Trasferire le regole senza modificare codici, quantità o limiti. Mostrare che lo storico accorpato può modificare l'utilizzabilità per cliente; non azzerare gli utilizzi. |
  | Prezzi specifici | Deduplicare solo condizioni e valori identici. Bloccare collisioni dell'indice univoco con valori differenti, senza scegliere arbitrariamente un prezzo. |
  | B2B | Trasferire profilo e relazioni quando non esiste collisione. Se entrambi hanno un profilo, deduplicare solo quando l'identità di valori e dipendenze è dimostrabile senza perdita; altrimenti bloccare. Nessuna scelta automatica tra ruoli, stati, riferimenti esterni o associazioni predefinite diversi. |
  | Extra properties | Trasferire valori sorgenti quando la destinazione non ne ha e l'assenza è verificabile. Su collisione mantenere una sola copia dei valori identici; bloccare valori diversi o presenza ambigua, senza sovrascrivere valori espliciti vuoti, zero o falsi. La semantica dei dati modulari resta al proprietario tramite il contratto del hook. |

  Riferimenti: chiavi e indici in `install-dev/data/db_structure.sql`; `src/PrestaShopBundle/Entity/Repository/CustomerB2bRepository.php`; `src/Core/ExtraProperty/Value/ExtraPropertyReader.php`, `ExtraPropertyWriter.php` e definizioni del sottosistema. Verificare tecnicamente la disponibilità dell'informazione sulla presenza del valore: il default restituito dal reader non prova che un valore sia stato scritto.

- [x] **D05 — Rendere esplicito il trasferimento degli accessi allo storico.**

  La destinazione acquisisce accesso a ordini e indirizzi della sorgente, anche con e-mail differente. Richiedere conferma esplicita di questa conseguenza. Non creare alias e-mail, inoltri o possibilità di accesso tramite le credenziali sorgenti. La ricerca guest con l'e-mail sorgente potrebbe cessare di trovare gli ordini trasferiti: mostrarlo nell'anteprima.

  Verifica statica completata: cambiare il solo `id_customer` non aggiorna una chiave già valorizzata e conservare la vecchia chiave ordine può impedire il download digitale alla destinazione registrata. Regola approvata: riallineare `cart.secure_key` e `orders.secure_key` di tutte le entità trasferite alla chiave destinazione, senza modificare quest'ultima o lo storico già appartenente alla destinazione. Esplicitare che vecchi link con chiave diversa non saranno più validi nei flussi interessati. Per pagamenti e checkout in corso applicare il limite accettato D06, senza introdurre blocchi automatici. Dettagli, limiti e test nel [documento 08](08-verifica-chiavi-carrelli-e-ordini.md).

  Riferimenti: `controllers/front/GuestTrackingController.php`, `OrderDetailController.php`, `OrderConfirmationController.php`, `classes/order/Order.php::getByReferenceAndEmail()` e `classes/Cart.php`.

- [x] **D06 — Limitare la protezione alla procedura e accettare il rischio di operazioni concorrenti.**

  Decisione concordata: mantenere transazione e rivalidazione finale dei dati, senza modificare checkout, pagamenti o callback e senza introdurre rilevamento/blocco automatico delle operazioni in corso. Una modifica rilevante rilevata rispetto all'anteprima richiede nuova anteprima e nuove conferme. La protezione dai doppi invii resta interna alla procedura; il relativo meccanismo va mantenuto semplice secondo il documento 07.

  L'operatore sceglie un momento adeguato ed è consapevole dell'interferenza possibile con nuove scritture e pagamenti. Richiedere avviso e conferma obbligatoria, validata lato server, come definito nel documento 01. Il requisito di coordinare tutti i percorsi concorrenti è escluso dal perimetro: eventuali lock sui due clienti non impediscono nuove relazioni o callback e non vanno presentati come garanzia globale.

  Il rischio residuo è accettato e non costituisce da solo motivo di rifiuto automatico. Restano bloccanti errori, incoerenze e conflitti effettivamente rilevati dalla procedura. Non promettere che transazione e rivalidazione finale impediscano tutte le condizioni di concorrenza. L'esecuzione asincrona e il trasferimento per lotti non sono introdotti implicitamente.

  Riferimenti dei limiti: `src/PrestaShopBundle/Service/Database/TransactionManager.php`, `src/Core/Repository/TransactionManagerInterface.php`, `classes/Cart.php`, `classes/PaymentModule.php` e `classes/order/Order.php`. Nessuna modifica di questi flussi di checkout/pagamento è prevista per coordinare l'accorpamento.

- [x] **D07 — Tracciare l'operazione con il logger nativo PrestaShop, senza nuove tabelle.**

  Registrare chi ha eseguito l'accorpamento, quando, shop e ID sorgente/destinazione con il logger nativo. Non copiare nomi, e-mail, credenziali, chiavi o contenuti dei dati trasferiti. Gli ID sono i soli riferimenti necessari; non introdurre una tabella, un'entità di accorpamento o un archivio degli esiti per questa finalità.

  Usare il servizio iniettato `prestashop.adapter.legacy.logger` (`src/Adapter/LegacyLogger.php`), definito in `src/PrestaShopBundle/Resources/config/services/adapter/common.yml`, che si appoggia al logger esistente. Rispettare configurazione e gestione dei log già presenti, senza nuova retention o configurazione dedicata. `classes/PrestaShopLogger.php::addLog()` applica soglie e filtri: il log non è un registro transazionale garantito né una prova persistente di idempotenza.

  Registrare il successo dopo il commit; un problema di logging successivo non annulla il trasferimento. Un messaggio di errore non deve far risultare annullata un'operazione già confermata nel database. La protezione dai doppi invii va gestita nella procedura, senza usare il log come stato applicativo. Il contratto dello step 2 prevede soltanto i due ID: nessun rapporto degli esiti o dichiarazione di compatibilità dei moduli viene imposto o archiviato.

## Criteri di accettazione funzionale

- [ ] CA01 — Solo il pulsante nella scheda apre la procedura; il client non può aggirare le validazioni del server.
- [ ] CA02 — Le quattro combinazioni guest/registrato funzionano secondo le regole approvate: il record `customer` destinazione resta invariato e nessun campo del record sorgente, comprese note e newsletter, viene copiato; il record sorgente viene eliminato dopo il trasferimento dei dati collegati.
- [ ] CA03 — Sono rifiutati shop differenti, clienti condivisi e dati fuori shop, sia nell'anteprima sia all'esecuzione.
- [ ] CA04 — I dati destinazione e gli ID storici sono preservati; nessun conflitto produce perdita silenziosa o concessione implicita di privilegi.
- [ ] CA05 — Il record cliente sorgente e le sue sessioni non esistono più dopo il successo; le relazioni trasferite restano intatte, il vecchio ID non consente autenticazione o recupero account e le chiavi di carrelli/ordini seguono la politica approvata.
- [ ] CA06 — Conferme mancanti, piano obsoleto o fallimenti bloccanti impediscono il completamento; il doppio invio non ripete gli effetti.
- [ ] CA07 — Transazione e rivalidazione finale rispettano le garanzie della procedura; la conferma del rischio concorrente è obbligatoria, senza promettere blocco di checkout/pagamenti o atomicità sui sistemi esterni.
- [ ] CA08 — Il logger nativo riceve dipendente, data, shop e ID coinvolti secondo la configurazione esistente, senza dati anagrafici, credenziali o nuove tabelle; il log non viene usato come stato transazionale della procedura.

## Chiusura dello step 1

Tutte le decisioni funzionali D01–D07 sono concordate e consolidate nel contesto. I criteri CA01–CA08 traducono tali regole in verifiche di implementazione; non sono spuntati perché la funzionalità completa non è ancora disponibile. Gli step 1 e 2 sono definiti; il primo blocco 3.1–3.3 è stato implementato con test progressivi, come descritto nel documento 09. Nessun trasferimento o cancellazione è stato implementato.
