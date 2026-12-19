// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Verifica funzionale delle chiavi di carrelli e ordini

## Esito e limiti della verifica

Verifica statica dei flussi nativi nel checkout locale. Nessuna modifica al codice e nessun test eseguito; non è una verifica delle integrazioni o dei moduli di pagamento installati.

Il campo pertinente è `secure_key`, presente in `customer`, `cart` e `orders`. Il valore esadecimale fornito nella discussione sembra un valore del campo: non occorre copiarlo nella documentazione o nei log.

**Cambiare soltanto `id_customer` non è sufficiente per tutti i flussi nativi.** In particolare il download di prodotti digitali per un cliente registrato confronta la chiave dell'ordine con quella del cliente corrente.

## Evidenze nel core

| Flusso | Comportamento verificato | Riferimento |
|---|---|---|
| Caricamento carrello | Copia la chiave del cliente solo quando quella del carrello è vuota o vale `-1`; una chiave già valorizzata non viene riallineata automaticamente. | `classes/Cart.php:220` |
| Associazione carrello al cliente durante il login | Assegna la chiave cliente al carrello recuperato o corrente. È un precedente nativo per il riallineamento, ma non aggiorna tutti i carrelli trasferiti. | `classes/Context.php:379` e `:394` |
| Nuovo carrello dal Back Office | Assegna la chiave del cliente al nuovo carrello. | `src/Adapter/Cart/CommandHandler/CreateEmptyCustomerCartHandler.php:62` |
| Validazione pagamento | Se una chiave viene fornita a `validateOrder()`, deve coincidere con quella del carrello; altrimenti l'operazione fallisce. | `classes/PaymentModule.php:339` |
| Creazione ordine | Assegna la chiave fornita dal chiamante oppure quella del cliente. Non è quindi garantito che ogni ordine preesistente abbia sempre la chiave del relativo cliente. | `classes/PaymentModule.php:935` |
| Conferma ordine | Verifica la chiave del link contro `orders.secure_key`. Il percorso ordine gratuito genera un link usando la chiave del carrello. | `controllers/front/OrderConfirmationController.php:88`, `:293` e `:317` |
| Download prodotti digitali | Per un proprietario registrato, confronta `orders.secure_key` con la chiave del cliente in contesto. Conservare la vecchia chiave può rimandare alla pagina di autenticazione anche la destinazione già autenticata. | `controllers/front/GetFileController.php:214` |
| Fattura PDF | Un link con chiave deve coincidere con la chiave dell'ordine; senza chiave, il percorso autenticato verifica l'ID del proprietario. | `controllers/front/PdfInvoiceController.php:51` e `:55` |
| File di personalizzazione | Il percorso con riferimento ordine usa anche la chiave ordine come prova di appartenenza. | `controllers/front/UploadController.php:66` e `:72` |
| Link generati dai dati ordine | Il presenter utilizza la chiave corrente dell'ordine per link di download e personalizzazioni. | `src/Adapter/Presenter/Order/OrderLazyArray.php:206` e `:569` |
| Guest tracking | Ricerca tramite riferimento ed e-mail del cliente attualmente collegato all'ordine. Cambiare proprietario può quindi cambiare l'e-mail utilizzabile. | `classes/order/Order.php:1594`, `controllers/front/GuestTrackingController.php:55` |

Il problema dei download è una conseguenza funzionale dimostrata dai controlli del codice nel caso di riassegnazione con chiavi diverse; non è stato riprodotto su un negozio in esecuzione e non è una segnalazione di vulnerabilità.

## Regola semplice approvata D05

1. Lasciare invariata `customer.secure_key` della destinazione e non modificare i suoi carrelli o ordini già presenti.
2. Sui carrelli trasferiti, assegnare la chiave della destinazione insieme al nuovo `id_customer`, compresi i carrelli già ordinati.
3. Sugli ordini trasferiti, assegnare la stessa chiave della destinazione insieme al nuovo `id_customer`. Considerare tutti gli ordini collegati a ciascun carrello trasferito e bloccare associazioni incoerenti a proprietari differenti.
4. Applicare gli aggiornamenti nella medesima transazione del trasferimento. Non limitare l'aggiornamento alle sole chiavi uguali a quella sorgente: chiavi differenti richiedono comunque una scelta esplicita, non una conservazione silenziosa. Una chiave destinazione non utilizzabile deve bloccare il piano, senza generarne automaticamente una nuova per l'account.
5. Richiedere la conferma della sostituzione delle chiavi e dell'effetto sui vecchi link; poi eliminare cliente sorgente e sessioni secondo D01.

Questa regola approvata sostituisce la precedente ipotesi di aggiornare solo i carrelli non ordinati con chiave uguale alla sorgente. Mantiene coerenti i controlli nativi con l'identità della destinazione senza aggiungere alias di vecchie chiavi, eccezioni ai controlli o modifiche ai controller Front Office.

## Conseguenze da rendere esplicite

- I vecchi link che contengono una chiave diversa dalla destinazione non saranno più validi per i flussi che verificano la chiave aggiornata, ad esempio conferma ordine e fatture con chiave. Non viene promesso il mantenimento di tutti i link già inviati.
- I link rigenerati dal core useranno le chiavi aggiornate; non prevedere reinvio automatico delle e-mail nella prima versione. Ogni superficie interessata va comunque verificata con test funzionali.
- Un riferimento ordine o l'e-mail storica non diventano alias per accedere ai dati trasferiti. Il guest tracking segue l'e-mail e il tipo del cliente destinazione.
- I controlli di pagamento possono rifiutare una callback che conservi la vecchia chiave del carrello. Secondo D06 non si introducono rilevamento o blocco automatico, né modifiche ai flussi di checkout/pagamento: l'operatore deve scegliere un momento adeguato e confermare obbligatoriamente il rischio.
- Non esiste una deduzione universale dello stato di una transazione remota dai soli dati nativi. Il supporto del modulo di pagamento va verificato prima di dichiarare gestibili callback e operazioni pendenti. Il hook non rende automaticamente compatibile un'integrazione.

Testo sintetico proposto nell'anteprima:

> Le chiavi di accesso degli ordini e dei carrelli trasferiti saranno associate al cliente di destinazione. I vecchi link con chiave diversa potrebbero non funzionare più. Non procedere con pagamenti in corso.

L'avviso sulle chiavi si accompagna alla conferma obbligatoria del rischio concorrente definita nel documento 01. Restano transazione e rivalidazione finale; non viene garantita l'assenza di checkout, pagamenti o callback durante l'accorpamento. Gli altri conflitti e le incoerenze rilevate restano bloccanti.

## Verifiche da eseguire in implementazione

- Carrelli aperti e ordinati, chiavi uguali/diverse/vuote/sentinella e chiave destinazione non utilizzabile.
- Ordini multipli per carrello e relazioni già incoerenti, senza modificare lo storico preesistente della destinazione.
- Download digitale della destinazione registrata dopo il trasferimento, con limiti e disponibilità del prodotto invariati.
- Conferma ordine, PDF e personalizzazioni: nuovo link funzionante e vecchio link con chiave diversa rifiutato nei flussi corrispondenti.
- Destinazione guest e registrata, e-mail uguali/diverse e comportamento effettivo del guest tracking.
- Validazione ordine e callback con vecchia/nuova chiave nei casi coperti; verifica dell'avviso e della conferma del rischio, senza introdurre un blocco delle operazioni pendenti o modifiche al checkout.
- Rollback completo, compreso il ripristino delle chiavi se il trasferimento fallisce.

## Stato della decisione

- [x] Completata la lettura mirata dei principali usi nativi delle chiavi.
- [x] Approvato il riallineamento di carrelli e ordini trasferiti e la conseguente invalidazione dei vecchi link con chiave differente.
- [x] Approvata D06: nessuna modifica al checkout o rilevamento/blocco dei pagamenti in corso; transazione, rivalidazione finale e conferma obbligatoria del rischio residuo.
- [ ] Eseguire i test funzionali sopra elencati durante gli step implementativi.
