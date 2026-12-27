// TODO <cnc> ========== ACCORPAMENTO UTENTI ========== DA ELIMINARE ALLA FINE =====

# Accorpamento manuale clienti: obiettivo e interfaccia

## Stato e perimetro

Analisi iniziale basata su PrestaShop `develop`, commit `3650393c061`, versione dichiarata `9.3.0`. Le decisioni concordate sono nel documento 06. Sul branch `feature/customer-account-merge` sono implementati il trasferimento e il flusso Back Office. La [roadmap](05-roadmap-di-implementazione.md) riporta le verifiche e le attività ancora aperte.

L'operazione trasferisce i dati di un cliente sorgente a un cliente destinazione, preservando i dati già presenti nella destinazione. Entrambi possono essere guest o registrati, con e-mail uguali o differenti.

A trasferimento riuscito eliminare fisicamente il record `customer` sorgente e le sessioni ad esso collegate. Indirizzi, ordini, carrelli, messaggi e altri dati da accorpare devono essere trasferiti prima della cancellazione; non conservarli su un account eliminato logicamente.

Esempio concordato: **B viene assorbito in A** significa sorgente B → destinazione A. Il record `customer` di A resta invariato; nessun campo del record `customer` di B viene copiato o concatenato su A. Credenziali, anagrafica, newsletter, opt-in, note e altri campi del record B vengono eliminati con esso. I dati collegati a B vengono invece trasferiti secondo le regole delle rispettive categorie.

**Unico punto di accesso previsto: pulsante nella scheda cliente.** Nessuna azione nell'elenco clienti, nessuna selezione dalla griglia e nessuna azione massiva. Una pagina guidata interna ospita la procedura, senza una nuova voce di menu.

**Vincolo concordato per la prima versione:** sorgente e destinazione devono avere lo stesso `id_shop`, coincidente con il negozio del contesto Back Office singolo. Bloccare l'operazione se il gruppo del negozio ha la condivisione clienti attiva, anche quando gli ordini non sono condivisi. Bloccare inoltre eventuali relazioni dei due clienti riferite ad altri negozi. Ripetere i controlli nell'anteprima e all'esecuzione; il solo filtro di ricerca non è sufficiente.

## Pulsante e navigazione

Nella toolbar della scheda compare «Accorpa con un altro cliente» per gli operatori autorizzati. Nei contesti «Tutti i negozi» e «Gruppo di negozi» il pulsante è disabilitato e invita a scegliere un singolo negozio. Il cliente visualizzato è inizialmente la sorgente. L'operatore può invertirne il ruolo durante la selezione o dall'anteprima.

Riferimenti esistenti:

- `src/PrestaShopBundle/Controller/Admin/Sell/Customer/CustomerController.php`: `viewAction()` e `getCustomerViewToolbarButtons()`.
- `src/PrestaShopBundle/Resources/views/Admin/Sell/Customer/view.html.twig`: scheda cliente e blocchi informativi.
- `src/PrestaShopBundle/Resources/config/routing/admin/sell/customer/customers.yml`: route della scheda e delle operazioni cliente.

La griglia e `CustomerGridDefinitionFactory.php` restano fuori dal perimetro dell'intervento.

## Flusso

1. Dalla scheda, aprire la procedura con la sorgente preselezionata.
2. Cercare l'altro account per ID, nome o e-mail senza ricaricare la pagina. La ricerca AJAX del negozio corrente esclude il cliente della scheda e gli account eliminati. Ogni risultato è un pulsante con ID, nome, e-mail, tipo di account e stato.
3. Rivedere la scheda del cliente scelto e la direzione. «Cambia cliente» riapre la ricerca. Nell'anteprima, i riquadri «Sorgente» e «Destinazione» mostrano il verso risultante prima della conferma.
4. Generare l'anteprima concordata: conteggi delle categorie native, conflitti, tabelle aggiuntive con `id_customer` non gestite dal core e moduli agganciati a `actionMergeCustomers` nel negozio corrente. I due elenchi sono informativi e non certificano la copertura dei dati esterni.
5. Richiedere conferma esplicita della direzione e della dismissione della sorgente, oltre alla checkbox obbligatoria relativa ai moduli.
6. Eseguire tramite POST. Al successo mostrare il riepilogo e aprire la destinazione; in caso di conflitto o anteprima obsoleta richiedere una nuova anteprima.

## Contenuto dell'anteprima concordato

- **Direzione B → A:** ID, nome ed e-mail dei due clienti, con B indicato come cliente da eliminare e A come destinazione. Esplicitare che tutti i campi del record `customer` B vengono eliminati senza copiarli su A.
- **Dati nativi:** conteggi per categoria, ad esempio indirizzi, ordini, carrelli, resi, note di credito, messaggi e conversazioni. Non mostrare l'elenco completo né il contenuto dei singoli record.
- **Conflitti:** mostrare eventuali condizioni bloccanti e la categoria interessata, senza un editor di risoluzione dei conflitti.
- **Tabelle aggiuntive:** elenco delle tabelle dell'installazione con il campo esatto `id_customer`, escluse quelle già gestite nativamente. Eventuale conteggio delle righe della sorgente, senza leggere o mostrare il contenuto dei dati modulari.
- **Moduli agganciati:** elenco dei moduli agganciati a `actionMergeCustomers` nel negozio corrente, con nome leggibile e tecnico quando disponibili. Usare le registrazioni native del hook, senza dichiarazioni aggiuntive richieste ai moduli e senza confondere aggancio e attivazione effettiva.
- **Conferme obbligatorie:** direzione ed eliminazione di B, sostituzione delle chiavi ed effetti sui vecchi link, compatibilità dei moduli e rischio di operazioni concorrenti. Devono essere esplicite, deselezionate inizialmente e validate anche dal server.
- **Azione finale:** «Conferma accorpamento», disponibile soltanto in assenza di conflitti bloccanti e con tutte le conferme selezionate; ripetere i controlli lato server.

Tenere separati gli elenchi di moduli e tabelle, affinché l'operatore possa individuare cosa approfondire. Non attribuire automaticamente una tabella a un modulo dal nome e non segnalare come certamente incompatibile un modulo sulla sola base della scansione. Un modulo agganciato potrebbe gestire solo parte dei propri dati; un riferimento esterno può non chiamarsi `id_customer` e non essere rilevato.

Nessuna anteprima dei contenuti dei moduli, nessun hook aggiuntivo per ottenerla e nessuna esecuzione di `actionMergeCustomers` durante l'anteprima. Ciascun modulo gestisce i propri dati soltanto durante l'accorpamento tramite il contratto a due ID.

Testo proposto per la checkbox, inizialmente deselezionata:

> Ho verificato la compatibilità dei moduli di terze parti con l'accorpamento clienti e comprendo che i loro dati potrebbero richiedere interventi specifici.

La conferma va validata anche lato server. La checkbox non attesta tecnicamente la compatibilità e non sostituisce la gestione degli errori.

Decisione concordata sulla concorrenza: non modificare checkout o flussi di pagamento e non introdurre un rilevamento/blocco automatico delle operazioni in corso. Aggiungere una conferma obbligatoria, validata lato server:

> Sono consapevole che l'accorpamento non blocca checkout o pagamenti e può interferire con operazioni in corso. Ho verificato che sia opportuno procedere e accetto questo limite.

Mantenere transazione e rivalidazione finale dei dati. Queste misure non garantiscono protezione da nuove scritture concorrenti; l'operatore deve eseguire l'accorpamento in un momento adeguato. La conferma è distinta da quella relativa ai moduli.

## Ricerca e tipo account

Riutilizzare il dominio di ricerca esistente:

- `src/Core/Domain/Customer/Query/SearchCustomers.php`.
- `src/Adapter/Customer/QueryHandler/SearchCustomersHandler.php`.
- `CustomerMergeController::searchAction()`, che applica i controlli del flusso e restituisce il frammento dei risultati AJAX.
- `src/PrestaShopBundle/Resources/views/Admin/Sell/Customer/Merge/`, che contiene selezione, anteprima e scheda condivisa del cliente.

Impostare `excludeGuests=false` e limitare la ricerca al negozio corrente, verificando l'esatta uguaglianza di `id_shop`. La ricerca nel gruppo condiviso è fuori perimetro. Il server deve verificare nuovamente selezione, autorizzazioni e vincoli concordati, indipendentemente dai risultati mostrati dal selettore.

Il tipo guest/registrato della destinazione rimane invariato. Il trasferimento registrato → guest è ammesso, ma non converte il guest né trasferisce le credenziali della sorgente. L'interfaccia deve esplicitare questa conseguenza.

La conversione guest esistente è un'operazione diversa: riferimenti `src/Adapter/Customer/CommandHandler/TransformGuestToCustomerHandler.php` e `src/PrestaShopBundle/Form/Admin/Sell/Customer/TransferGuestAccountType.php`.

## Documenti collegati

- [02 - Architettura e componenti](02-architettura-e-componenti.md)
- [03 - Dati nativi e regole di accorpamento](03-dati-nativi-e-regole-di-accorpamento.md)
- [04 - Hook, moduli, rischi e test](04-hook-moduli-rischi-e-test.md)
