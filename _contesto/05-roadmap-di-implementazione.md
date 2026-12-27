// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Roadmap di implementazione dell'accorpamento clienti

## Perimetro e avanzamento

Direttiva trasversale concordata: [implementazione semplice e conforme ai pattern PrestaShop](07-principi-di-semplicita-e-conformita.md). I sottostep non impongono un componente distinto per ogni attività; le astrazioni aggiuntive vanno motivate.

Seguire gli standard PrestaShop anche per infrastruttura e test: nessun utilizzo di SQLite; usare MySQL/MariaDB quando serve un database. Avvisare preventivamente l'utente prima di introdurre strumenti, dipendenze o approcci diversi da quelli esistenti nel progetto. I test sono stati adeguati a KernelTestCase e alla connessione MySQL/MariaDB del progetto; l'utente ha verificato lo step 3 con 61 test e 2015 asserzioni. Le esecuzioni dei nuovi test restano affidate all'utente.

Unico punto di accesso: pulsante nella scheda cliente. La procedura comprende selezione della destinazione, anteprima, conferme obbligatorie e accorpamento, inclusa l'integrazione con `actionMergeCustomers`.

Vincolo multistore già concordato: stesso `id_shop` per entrambi i clienti, contesto negozio singolo corrispondente, condivisione clienti disattivata nel gruppo e nessuna relazione fuori shop. I clienti condivisi sono esclusi anche quando gli ordini sono separati. Le verifiche vanno ripetute nell'anteprima e all'esecuzione.

Questa roadmap pianifica il lavoro; non avvia l'implementazione. Le decisioni funzionali dello step 1 sono approvate. Per lo step 2 è concordato il hook convenzionale con i soli ID sorgente e destinazione; nomi consigliati `sourceCustomerId` e `targetCustomerId`. Le precedenti proposte di rapporti degli esiti e protocolli aggiuntivi sono escluse.

Spuntare un sottostep quando risultato e verifica sono completati. Spuntare lo step principale soltanto quando tutti i suoi sottostep sono conclusi e il relativo criterio di completamento è soddisfatto. Le verifiche vanno eseguite durante ciascuno step; lo step 6 completa la copertura trasversale.

## Checklist

Step 1 completato: [regole funzionali D01–D07](06-regole-funzionali-da-approvare.md) approvate e consolidate. Step 2 definito nel [documento 04](04-hook-moduli-rischi-e-test.md): soltanto due ID, responsabilità dei dati esterni ai moduli e normale semantica del dispatcher. I nomi consigliati sono `sourceCustomerId` e `targetCustomerId`. Implementazione e test restano negli step successivi.

- [x] **1. Definire le regole funzionali e risolvere le decisioni aperte**
  - [x] 1.1 Confermare il comportamento delle quattro combinazioni guest/registrato, con e-mail uguali o differenti, mantenendo il tipo della destinazione.
  - [x] 1.2 Completare le regole per gruppi, coupon, prezzi specifici ed extra properties; è concordata l'eliminazione di tutti i campi `customer` sorgenti, comprese note e consensi, senza copiarli sulla destinazione.
  - [x] 1.3 Definire i conflitti B2B e commerciali: deduplicare soltanto collisioni identiche senza perdita di relazioni, bloccare valori diversi o confronti ambigui.
  - [x] 1.4 Dettagliare i controlli del vincolo multistore concordato: stesso `id_shop`, negozio corrente corrispondente, gruppo senza condivisione clienti e assenza di relazioni fuori shop, anche indirette.
  - [x] 1.5 Approvare le regole di accesso e riallineamento delle `secure_key` di carrelli/ordini dopo la verifica statica del documento 08; l'eliminazione fisica del cliente sorgente e delle sue sessioni dopo il trasferimento è già concordata.
  - [x] 1.6 Definire tracciabilità tramite logger nativo e relativa gestione già esistente, senza nuove tabelle; concorrenza secondo D06, senza modifiche al checkout.
  - [x] 1.7 Consolidare le decisioni nei documenti di analisi e definire i criteri di accettazione.

  **Completamento:** regole e casi esclusi documentati; nessuna decisione essenziale alla correttezza del trasferimento lasciata implicita.

- [x] **2. Definire il contratto di `actionMergeCustomers`**
  - [x] 2.1 Definire due soli parametri interi nell'array degli hook; nomi consigliati `sourceCustomerId` e `targetCustomerId`, nessun dato aggiuntivo.
  - [x] 2.2 Collocare il hook dopo i trasferimenti nativi e prima dell'eliminazione sorgente e del commit, con sorgente ancora leggibile.
  - [x] 2.3 Escludere partecipanti attesi, rapporti degli esiti e valori di ritorno obbligatori; il modulo decide cosa fare con i propri dati.
  - [x] 2.4 Documentare normale gestione delle eccezioni e limiti del rollback; dati esterni, effetti non transazionali e nuovi tentativi restano responsabilità del modulo.
  - [x] 2.5 Escludere hook aggiuntivi di prevalidazione e notifiche, senza esecuzione del hook durante l'anteprima.
  - [x] 2.6 Mantenere diagnostica delle tabelle e checkbox moduli senza dichiarazioni di copertura o certificazione della compatibilità.
  - [x] 2.7 Documentare array dei parametri, direzione B → A, nessun modulo, normale esecuzione e limiti degli errori propagati/intercettati.

  **Completamento:** un modulo può implementare il contratto senza interpretazioni ambigue; garanzie e limiti sono espliciti.

- [x] **3. Implementare anteprima, validazioni e rilevamento delle tabelle**
  - [x] 3.1 Introdurre query, DTO, handler, validatore e repository coerenti con CQRS e con le convenzioni del branch.
  - [x] 3.2 Applicare controlli su identità, stato account e vincolo multistore concordato; rilevare relazioni fuori shop di entrambi i clienti e condividere le regole con la futura esecuzione.
  - [x] 3.3 Calcolare conteggi e conflitti delle categorie native e delle relazioni indirette, senza mostrare contenuti o elenco completo dei record.
  - [x] 3.4 Rilevare le tabelle con `id_customer`, escludendo dal rapporto residuo quelle già gestite nativamente; nessuna scrittura automatica sulle tabelle sconosciute.
  - [x] 3.5 Fornire due elenchi separati: tabelle esterne residue con `id_customer` e moduli agganciati a `actionMergeCustomers` nel negozio corrente. Nessun contenuto modulare, attribuzione automatica tabella/modulo o certificazione della copertura.
  - [x] 3.6 Definire e implementare il controllo di validità dell'anteprima e delle modifiche intervenute prima dell'esecuzione.
  - [x] 3.7 Far eseguire all'utente i test predisposti per verificare che l'anteprima non modifichi dati né invochi il hook, rappresenti casi validi/bloccanti e non richieda un'anteprima ai moduli. Esecuzione del 20 dicembre 2026 con KernelTestCase e MySQL/MariaDB: 61 test superati e 2015 asserzioni su PHP 8.5.10/PHPUnit 10.5.63. Deprecazioni da classificare; nessun errore o fallimento dei test segnalato.

  **Completamento:** anteprima affidabile e senza effetti collaterali, utilizzabile dal futuro flusso Back Office.

  Primo blocco 3.1–3.3 verificato storicamente con 47 test e 188 asserzioni su PHP 8.1/SQLite: [documento 09](09-stato-primo-blocco-anteprima.md). L'intero test d'integrazione dell'anteprima è stato successivamente verificato dall'utente su MySQL/MariaDB con 61 test e 2015 asserzioni: [documento 10](10-stato-secondo-blocco-anteprima.md). Step 3 concluso; le deprecazioni restano da classificare. Nessun trasferimento, cancellazione o interfaccia Back Office implementati.

- [x] **4. Implementare trasferimento nativo e transazione**
  - [x] 4.1 Introdurre comando, handler e servizi di accorpamento con connessione condivisa e rivalidazione del piano, compresi uguaglianza di `id_shop`, condivisione clienti disattivata e assenza di relazioni fuori shop.
  - [x] 4.2 Implementare rivalidazione finale ed eventuali lock interni all'accorpamento; non estendere il coordinamento a checkout, pagamenti o callback.
  - [x] 4.3 Trasferire integralmente indirizzi, ordini, resi, note di credito, carrelli, conversazioni, messaggi e collegamenti statistici, preservando ID e contenuti e aggiornando soltanto `id_customer` e i riferimenti tecnici necessari, comprese le chiavi secondo D05.
  - [x] 4.4 Gestire gruppi, regole personali, prezzi specifici, B2B ed extra properties secondo le politiche approvate.
  - [x] 4.5 Eliminare fisicamente cliente sorgente e sessioni solo dopo il trasferimento, il hook e i controlli finali; non riutilizzare indiscriminatamente la cancellazione cliente ordinaria. Metodo collegato al handler e verificato nel flusso completo.
  - [x] 4.6 Integrare logger nativo dopo commit, protezione dal doppio invio con controlli e lock interni e invalidazione delle cache; nessun registro dedicato o recupero garantito dell'esito dopo risposta persa.
  - [x] 4.7 Predisporre il dispatch del hook con i due ID prima della cancellazione sorgente e del commit, senza rendere disponibile l'operazione all'interfaccia.
  - [x] 4.8 Verificare integrità, conservazione dei dati destinazione, conflitti, rollback e idempotenza del trasferimento nativo.

  **Completamento:** trasferimento nativo verificato, con gestione atomica delle scritture sulla connessione prevista e senza esposizione prematura dal Back Office.

  Blocco 4.1–4.2 verificato dall'utente: 5 test unitari con 12 asserzioni e 84 test d'integrazione con 2751 asserzioni, tutti superati. Sono presenti comando e handler CQRS, transazione DBAL autonoma, lock sui due clienti in ordine di ID e rivalidazione condivisa dell'anteprima. Il comando termina esplicitamente con `NOT_IMPLEMENTED` finché manca il trasferimento, senza segnalare un falso successo. Lo step 4 resta aperto per 4.3–4.8; deprecazioni ancora da classificare. Dettagli nel [documento 11](11-stato-primo-blocco-esecuzione.md).

  Blocco 4.3–4.5 predisposto e verificato: 10 test unitari/23 asserzioni e 102 test d'integrazione/3325 asserzioni superati. Dopo l'arresto iniziale, l'utente ha autorizzato l'analisi delle deprecazioni: corrette le cause nelle fixture e nella configurazione delle connessioni di test; deprecazioni dirette ridotte da 3897 a zero. Restano avvisi del kernel/dipendenze e dello schema XML generale, classificati nel [documento 12](12-stato-secondo-blocco-esecuzione.md). 4.3–4.4 conclusi; il metodo di 4.5 è verificato ma va ancora collegato dopo il hook in 4.7. Il handler resta bloccato con rollback fino a tale integrazione.

  Stato corrente: collegati hook e cancellazione, rimossa l'indisponibilità temporanea, aggiunti logger dopo commit, invalidazione cache e distinzione degli errori successivi al commit. Dopo 11 test unitari/25 asserzioni e 7 casi mirati/241 asserzioni, l'utente ha completato la suite MySQL/MariaDB: **115 test superati, 3762 asserzioni**, nessuna deprecazione diretta segnalata. Lo step 4 è concluso. Corretto anche il test di rollback segnalato da PHPStan con `deadCode.unreachable`; l'analisi statica resta da riconfermare in CI. Dettagli nel [documento 13](13-completamento-esecuzione-nativa.md), che supera gli stati temporanei dei blocchi precedenti. Registrazione del hook, interfaccia e verifiche con modulo installabile restano negli step 5–6.

- [x] **5. Integrare hook e flusso nella scheda cliente**
  - [x] 5.1 Registrare `actionMergeCustomers` in `install-dev/data/xml/hook.xml` per le nuove installazioni. La registrazione per gli aggiornamenti è prevista al punto 6.12.
  - [x] 5.2 Verificare il collegamento al dispatcher standard dell'hook nel punto transazionale definito. I test di integrazione dello step 4 coprono i parametri, l'ordine del dispatch e il rollback in caso di eccezione propagata. La prova con un modulo installabile è prevista al punto 6.11.
  - [x] 5.3 Aggiungere esclusivamente il pulsante nella toolbar della scheda cliente e le route della procedura guidata.
  - [x] 5.4 Implementare ricerca, selezione, visualizzazione della direzione e inversione sorgente/destinazione.
  - [x] 5.5 Implementare l'anteprima del documento 01: direzione B → A, conteggi nativi, conflitti, elenchi tabelle/moduli e conferme obbligatorie su eliminazione, chiavi/link, moduli e rischio concorrente. Abilitare l'azione finale soltanto con tutte le conferme e senza conflitti; validare lato server.
  - [x] 5.6 Applicare permessi di lettura, modifica e cancellazione, CSRF, restrizione demo e protezione da richieste manipolate o anteprime obsolete. Conservare in sessione l'ultima anteprima valida, associata a operatore, negozio e coppia ordinata di clienti.
  - [x] 5.7 Implementare esito, messaggi tradotti e apertura della destinazione; gestire errori senza dichiarare successi parziali come completi.
  - [x] 5.8 Verificare il percorso completo dalla scheda. I test HTTP coprono accorpamento con direzione invertita, conferma moduli mancante, CSRF e anteprima obsoleta. Esecuzione del 26 dicembre 2026 su MariaDB: 4 test superati e 28 asserzioni, con deprecazioni. Il dispatch è coperto dai test dello step 4, con prova tramite modulo installabile al punto 6.11.

  **Completamento:** flusso completo accessibile solo dalla scheda cliente, con hook operativo e conferme effettivamente obbligatorie.

- [ ] **6. Completare i test e la verifica finale**
  - [x] 6.1 Verificare regole, dati, conflitti e transazioni. Suite del 26 dicembre 2026: 11 test unitari (25 asserzioni) e 121 test d'integrazione MariaDB (3965 asserzioni), con deprecazioni.
  - [x] 6.2 Coprire tutte le combinazioni guest/registrato, e-mail uguali/diverse, account invalidi e inversione della direzione. La suite esegue il comando con tutte le otto combinazioni di tipo account e uguaglianza delle e-mail.
  - [x] 6.3 Coprire successo nello stesso shop e rifiuto di shop diversi, clienti condivisi con ordini separati, contesti errati e relazioni fuori shop; verificare anche B2B, prezzi, gruppi, consensi, extra properties e relazioni storiche.
  - [x] 6.4 Verificare i due parametri del merge, l'assenza di moduli, i moduli disabilitati e le eccezioni. La suite del merge copre il rollback con connessione condivisa e la persistenza delle scritture confermate su una seconda connessione. I quattro test del dispatcher legacy confermano il comportamento delle eccezioni intercettate e propagate. La prova con modulo installabile resta al 6.11.
  - [x] 6.5 Verificare doppio invio, mancata rielaborazione della sorgente eliminata dopo risposta persa, anteprima obsoleta, rivalidazione finale e conferma del rischio concorrente. Rimane il limite concordato per checkout e callback concorrenti.
  - [x] 6.6 Verificare pulsante, selezione, inversione dall'anteprima, quattro conferme, permessi, CSRF e anteprima obsoleta. La suite HTTP del 26 dicembre 2026 ha superato 11 test e 101 asserzioni, con deprecazioni. Il caso permessi usa il voter reale con un profilo abilitato alla lettura e alla modifica ma privo del permesso di cancellazione.
  - [x] 6.7 Verificare sullo schema reale i dati letti dal Front Office dopo il merge: credenziali, ordini, fatture, note di credito, resi, carrelli, tracciamento guest e chiavi dei link storici. Le verifiche usano i metodi del core su destinazioni registrate e guest. Il collaudo non include il rendering delle pagine o dei PDF in un browser.
  - [x] 6.8 Verificare il volume e la registrazione del hook per le nuove installazioni. La prova MariaDB ha trasferito 2.000 carrelli preservandone 250 già presenti; il caso isolato ha impiegato circa 3 secondi, incluso il setup, nell'ambiente locale. La suite HTTP ha verificato la presenza di `actionMergeCustomers` nel database installato. La registrazione e la verifica sugli aggiornamenti restano al 6.12.

  - [x] 6.9 Rivedere il codice e semplificare nomi, responsabilità e confronti ripetuti. Dopo il refactor sono passati 121 test di integrazione MariaDB (3965 asserzioni), 12 test HTTP (114 asserzioni) e il controllo Twig dei template di accorpamento. Le suite segnalano deprecazioni. Le verifiche coprono le regole concordate e il percorso Back Office, inclusa la ricerca AJAX. Restano i limiti relativi alle scritture concorrenti di checkout e moduli, il collaudo con modulo installabile e l'aggiornamento delle installazioni esistenti.
    - [x] 6.9.1 Rendere più leggibili il trasferimento, il confronto delle relazioni e la costruzione dell'anteprima. Usare le costanti di dominio per i messaggi di conflitto.
    - [x] 6.9.2 Chiarire nei PHPDoc l'origine del token, l'ordine dei lock e le condizioni del trasferimento nativo.
    - [x] 6.9.3 Verificare commenti e TODO, allineare i documenti 01–02 all'interfaccia AJAX e all'esecuzione effettiva. I marker iniziali restano fino alla conclusione prevista.

  - [x] 6.10 Aggiornato il [contesto ufficiale Customer](../.ai/Domain/Customer/CONTEXT.md) con le regole per mantenere l'accorpamento quando si aggiungono tabelle o relazioni: conteggi, conflitti, controllo del negozio, rivalidazione, trasferimento e test. Documentati il perimetro di `TRANSFER_TABLES`, la gestione dedicata delle relazioni indirette e delle proprietà extra e i limiti della scansione di `id_customer`.

  // TODO <cnc-notice> ========== ACCORPAMENTO UTENTI ========== >>>>>>>>>> SONO ARRIVATO QUI: devo ripartire dal punto 6.11
  - [ ] 6.11 Creare il modulo di prova installabile `customermergetest` in `tests/Resources/modules/customermergetest/`, utilizzabile dai test d'integrazione con MySQL/MariaDB e copiabile in `modules/` per la prova manuale nel Back Office di sviluppo.
    - [ ] 6.11.1 All'installazione, creare la tabella InnoDB `PREFIX_customermergetest_record` con il prefisso dell'installazione, una chiave primaria autonumerica, `id_customer` con indice non univoco e `test_value`. Agganciare il modulo a `actionMergeCustomers` e a `displayAdminCustomers`. Rimuovere la tabella del modulo alla disinstallazione.
    - [ ] 6.11.2 Aggiungere un riquadro nella scheda cliente per leggere le righe e salvarne di nuove per quel cliente. Nei test d'integrazione, preparare righe per sorgente e destinazione. Implementare `actionMergeCustomers` usando `sourceCustomerId` e `targetCustomerId` per aggiornare solo `id_customer`, conservando gli ID delle righe, i valori di prova e i dati già presenti nella destinazione.
    - [ ] 6.11.3 Verificare che l'anteprima elenchi la tabella aggiuntiva e il modulo agganciato, senza invocare il hook o modificare le righe.
    - [ ] 6.11.4 Eseguire un accorpamento completo e verificare trasferimento delle righe sorgenti, conservazione di quelle destinazione e assenza di riferimenti residui al cliente eliminato nella tabella del modulo. Verificare anche la diagnostica con modulo disabilitato o hook non agganciato, senza trasferimenti automatici del core sulla tabella.
    - [ ] 6.11.5 Dopo aver creato e collaudato il modulo, verificare che il [promemoria per la PR](14-promemoria-per-la-pr.md) corrisponda al modulo effettivamente realizzato. Aggiornare, se necessario, percorso, installazione, nomi nel Back Office e passaggi di «How to test».

  - [ ] 6.12 Alla fine, quando si preparerà la PR core della funzionalità, preparare anche una PR dedicata nel repository del modulo `autoupgrade` per registrare `actionMergeCustomers` negli aggiornamenti delle installazioni esistenti. Coordinare release di destinazione e riferimenti fra le due PR. Questa attività non va anticipata nel blocco 5.1–5.2; in quel blocco rimane la modifica del catalogo XML del core per le nuove installazioni. La pubblicazione delle PR avverrà su esplicita richiesta dell'utente.

  Per il modulo di prova da includere nella PR e i passaggi da riportare in «How to test», usare il [promemoria per la PR](14-promemoria-per-la-pr.md).

  **Completamento:** verifiche pertinenti superate, modulo di prova verificato, intervento autoupgrade coordinato nella fase finale delle PR e limiti documentati; nessuna pubblicazione o gestione automatica di PR implicita nella roadmap.

## Dipendenze e riferimenti

Ordine previsto: 1 → 2 → 3 → 4 → 5 → 6. I primi due step sono di definizione e precedono l'implementazione. La verifica di ciascuno step precede il successivo.

- [01 - Obiettivo e flusso interfaccia](01-obiettivo-e-flusso-interfaccia.md)
- [02 - Architettura e componenti](02-architettura-e-componenti.md)
- [03 - Dati nativi e regole di accorpamento](03-dati-nativi-e-regole-di-accorpamento.md)
- [04 - Hook, moduli, rischi e test](04-hook-moduli-rischi-e-test.md)
- [06 - Regole funzionali da approvare](06-regole-funzionali-da-approvare.md)
- [07 - Semplicità e conformità](07-principi-di-semplicita-e-conformita.md)
- [08 - Verifica delle chiavi di carrelli e ordini](08-verifica-chiavi-carrelli-e-ordini.md)
- [09 - Stato del primo blocco dell'anteprima](09-stato-primo-blocco-anteprima.md)
- [10 - Stato del secondo blocco dell'anteprima](10-stato-secondo-blocco-anteprima.md)
- [11 - Stato del primo blocco di esecuzione](11-stato-primo-blocco-esecuzione.md)
- [12 - Stato del secondo blocco di esecuzione](12-stato-secondo-blocco-esecuzione.md)
- [13 - Completamento dell'esecuzione nativa](13-completamento-esecuzione-nativa.md)
