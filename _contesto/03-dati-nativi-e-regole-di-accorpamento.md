// TODO <cnc> ========== ACCORPAMENTO UTENTI ========== DA ELIMINARE ALLA FINE =====

# Dati nativi e regole di accorpamento

## Principio generale

Decisione approvata D03: trasferire integralmente le entità collegate, preservandone ID e contenuti. Dove la relazione è diretta, aggiornare `id_customer` dalla sorgente alla destinazione; aggiornare inoltre solo i riferimenti tecnici necessari alla nuova appartenenza, come le `secure_key` secondo D05. Le relazioni indirette rimangono collegate tramite gli ID preservati, senza duplicare o riscrivere i record. Non ricalcolare ordini, sommare prodotti, deduplicare indirizzi o modificare stati, date e testi per effetto dell'accorpamento. D04 è approvata: nelle collisioni di associazioni o chiavi univoche eliminare solo duplicati identici senza perdere relazioni; bloccare valori diversi o confronti ambigui.

Preservare la destinazione, aggiungere le relazioni della sorgente e bloccare i conflitti non risolvibili senza perdita di dati o cambiamenti commerciali impliciti. Non applicare un aggiornamento indistinto di tutte le colonne `id_customer`.

Fonte dell'inventario statico: `install-dev/data/db_structure.sql` del checkout esaminato. I nomi seguenti omettono il prefisso configurato del database. L'inventario va confrontato con lo schema effettivo prima dell'esecuzione.

Prima di pianificare i trasferimenti, verificare lo stesso `id_shop` dei due clienti e il contesto negozio singolo corrispondente; bloccare gruppi con condivisione clienti attiva e relazioni fuori shop. Il controllo riguarda entrambi i clienti e include ordini, carrelli, conversazioni, condizioni commerciali e associazioni B2B secondo lo scope effettivo di ciascuna entità. Per tabelle prive di `id_shop`, ricostruire lo scope dalle relazioni; distinguere i dati globali legittimi dai riferimenti a uno specifico altro negozio. Non applicare un filtro che nasconda dati fuori perimetro.

## Inventario e comportamento proposto

| Tabella o categoria | Regola |
|---|---|
| `customer` | Lasciare invariato il record destinazione. Nessun campo sorgente viene copiato, anche se il corrispondente campo destinazione è vuoto. Eliminare fisicamente l'intero record sorgente dopo il trasferimento dei dati collegati. Nessuna conversione guest implicita. |
| Consensi in `customer` | Newsletter, opt-in e relativa provenienza della sorgente vengono eliminati con il record sorgente. I valori già presenti nella destinazione restano invariati. |
| Annotazioni cliente (`customer.note`) | Eliminare le note della sorgente con il suo record: nessuna concatenazione alle note destinazione, che restano invariate. Distinguere le note anagrafiche da messaggi, conversazioni e note di credito, che sono entità collegate da trasferire. |
| `address` | Riassegnare mantenendo ID, contenuto, alias e stato, inclusi indirizzi storici/eliminati; nessuna deduplicazione automatica. |
| `orders` | Riassegnare il cliente mantenendo ID, riferimenti, importi, stati, indirizzi e documenti storici. Non ricalcolare gli ordini. |
| `order_return`, `order_slip` | Riassegnare il cliente in modo coerente con gli ordini trasferiti. |
| `cart` | Trasferire i carrelli separatamente, conservando prodotti, personalizzazioni e relazioni; non sommare quantità e non sostituire automaticamente il carrello corrente della destinazione. |
| `customer_thread`, `message` | Riassegnare il cliente preservando contenuti e relazioni. Conservare l'e-mail storica delle conversazioni e verificare come viene usata dalle risposte successive. |
| `cart_rule` | Trasferire le regole personali mantenendo ID, codici, quantità e restrizioni. Controllare i limiti per cliente calcolati sullo storico accorpato. |
| `specific_price` | Confrontare le chiavi e i valori prima del trasferimento. Deduplicare solo condizioni e valori identici; bloccare collisioni con condizioni economiche diverse. |
| `customer_group` | Unire senza duplicati, mantenendo il gruppo predefinito destinazione. Il core consente l'assegnazione dei gruppi senza un divieto generale legato al tipo guest/registrato: non introdurre un blocco basato soltanto sui gruppi predefiniti. Evidenziare le nuove appartenenze e rispettare eventuali vincoli nativi effettivi. |
| `guest` | Riassegnare il collegamento al cliente, conservando ID guest e statistiche/connessioni collegate. |
| `customer_session` | Eliminare le sessioni della sorgente; non trasformarle in sessioni della destinazione. |

L'indice univoco composto di `specific_price` e la chiave composta di `customer_group` rendono necessario un trattamento esplicito delle collisioni. Non usare strategie SQL che ignorino silenziosamente gli errori.

Fatture, dettagli ordine, pagamenti, personalizzazioni e `customer_message` sono collegati anche attraverso altre entità: preservando gli ID di ordini, carrelli e conversazioni, restano associati senza duplicarli. Anche queste relazioni indirette vanno incluse nelle verifiche di integrità.

## B2B presente nel branch

Lo schema contiene `customer_b2b`, con unicità su `id_customer`, e `business_entity_customer_b2b`, collegata tramite `id_customer_b2b` e con unicità per azienda/cliente B2B.

Occorre trattare:

- trasferimento del profilo quando esiste solo sulla sorgente;
- collisione fra due profili B2B;
- appartenenze alle aziende, ruolo, stato, riferimento esterno e associazione predefinita;
- conseguenze autorizzative, senza concedere automaticamente ruoli più elevati.

Applicare D04: deduplicare una collisione solo se valori e dipendenze possono essere preservati integralmente e risultano identici; altrimenti bloccare. Non scegliere automaticamente fra ruoli, stati, riferimenti esterni o associazioni predefinite differenti. Non eliminare le aziende condivise con altri clienti.

Riferimenti: `install-dev/data/db_structure.sql`, `src/PrestaShopBundle/Entity/Repository/CustomerB2bRepository.php` e `src/PrestaShopBundle/Entity/B2B/`.

## Extra properties presenti nel branch

Il sottosistema può creare tabelle dinamiche `{tabella}_extra`, `{tabella}_extra_lang` e `{tabella}_extra_shop`, secondo gli scope ammessi dall'entità. Non tutte sono necessariamente presenti o applicabili al cliente.

Usare il registro delle definizioni per individuare proprietà e storage effettivi. Distinguere assenza di valore, valore esplicito e default: trasferire in assenza certa, deduplicare valori identici e bloccare valori differenti o presenza ambigua secondo D04. Non sovrascrivere valori destinazione espliciti. Per proprietà di un modulo, demandare i conflitti di significato al proprietario; evitare che procedura nativa e hook trasferiscano lo stesso valore due volte.

Riferimenti:

- `src/Core/ExtraProperty/Definition/ExtraPropertyDefinitionRepositoryInterface.php`.
- `src/Core/ExtraProperty/Value/ExtraPropertyReader.php`.
- `src/Core/ExtraProperty/Value/ExtraPropertyWriter.php`.
- `src/Core/ExtraProperty/Schema/ExtraPropertySchemaManager.php`.
- `.ai/Component/ExtraProperty/CONTEXT.md`.

## Identità, accessi e dati storici

Non copiare password, token di recupero o chiavi del cliente sorgente nella destinazione. Eliminare il record sorgente e le sue sessioni al termine del trasferimento; verificare che autenticazione e recupero account non possano più usare il vecchio ID, anche nei percorsi legacy.

Il campo pertinente del carrello è `cart.secure_key`; il valore esadecimale indicato durante la discussione sembra un suo contenuto, non un nome di colonna. In `classes/Cart.php`, il costruttore copia `customer.secure_key` solo quando la chiave del carrello è vuota o vale `-1`; la duplicazione del carrello la assegna dal cliente. Cambiare soltanto `id_customer` non riallinea quindi una chiave già valorizzata.

La verifica statica è raccolta in [08 - Chiavi di carrelli e ordini](08-verifica-chiavi-carrelli-e-ordini.md). Regola approvata D05: riallineare alla chiave destinazione tutti i carrelli e gli ordini trasferiti, nella stessa transazione e senza modificare le entità già presenti sulla destinazione. Non modificare la chiave del cliente destinazione. Bloccare incoerenze nelle relazioni e chiave destinazione non utilizzabile. Non aggiungere rilevamento o blocco di pagamenti/checkout in corso: il relativo rischio è accettato secondo D06.

Non basta conservare le chiavi storiche degli ordini: `controllers/front/GetFileController.php:214` confronta la chiave dell'ordine con quella del cliente corrente per i proprietari registrati. Viceversa, aggiornare le chiavi invalida vecchi link con chiave differente e può interferire con callback di pagamento. Mostrare queste conseguenze e richiedere la conferma obbligatoria del rischio di operazioni concorrenti. Restano transazione e rivalidazione finale, senza garanzia di coordinamento con pagamenti o checkout. Nessun test eseguito e nessuna garanzia estesa ai moduli non verificati.

Con e-mail differenti, il guest tracking basato sul nuovo proprietario può cambiare; inoltre la destinazione acquisisce accesso a ordini e indirizzi della sorgente. Queste conseguenze devono essere esplicite nell'anteprima.

Riferimenti:

- `controllers/front/GuestTrackingController.php`.
- `controllers/front/OrderDetailController.php`.
- `controllers/front/OrderConfirmationController.php`.
- `classes/order/Order.php`, in particolare `getByReferenceAndEmail()`.
- `classes/Cart.php` e `classes/Customer.php`.
- `src/Adapter/Session/Repository/CustomerSessionRepository.php`.
