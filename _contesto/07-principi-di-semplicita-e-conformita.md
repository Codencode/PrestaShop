// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Semplicità di implementazione e conformità PrestaShop

## Direttiva concordata

Implementare la funzionalità nel modo più semplice possibile, rispettando standard, direttive e pattern del branch PrestaShop esaminato. La semplicità riguarda struttura e perimetro: restano obbligatori integrità dei dati, validazioni server, permessi, conferme e gestione esplicita degli errori.

I vincoli già concordati restano invariati: pulsante solo nella scheda cliente, guest e registrati anche con e-mail diverse, stesso shop, clienti non condivisi, blocco delle relazioni fuori shop e hook `actionMergeCustomers`.

## Standard del progetto e comunicazione preventiva

Attenersi agli standard, alle direttive e ai pattern esistenti di PrestaShop in tutta la funzionalità, inclusi codice, architettura, dipendenze, strumenti e test. Prima di introdurre strumenti, dipendenze, infrastrutture o approcci diversi da quelli già adottati nel progetto, avvisare l'utente spiegando necessità, differenze e alternative native; non introdurli silenziosamente. I nuovi componenti necessari alla funzionalità devono seguire i pattern esistenti.

Non utilizzare SQLite, nemmeno in memoria, per i test di questa funzionalità. Usare l'infrastruttura di test PrestaShop esistente e MySQL/MariaDB per le verifiche che richiedono un database. Non sostituire l'ambiente del progetto con dipendenze di altri checkout.

I test inizialmente predisposti con SQLite sono stati adeguati a KernelTestCase e alla connessione MySQL/MariaDB del progetto; l'esecuzione resta da effettuare prima di considerare completato lo step 3. Gli esiti SQLite storici restano documentati come tali e non attestano la conformità alla nuova direttiva. L'esecuzione dei test resta affidata all'utente, come concordato.

Le astrazioni aggiuntive dei documenti precedenti sono proposte da valutare, non requisiti già approvati. Le decisioni D01–D07 sono concordate: lo step 1 è completato sul piano funzionale. D04 blocca conflitti con valori diversi e deduplica soltanto collisioni identiche; D07 usa il logger nativo senza nuove tabelle.

## Struttura minima consigliata

- Riutilizzare ricerca clienti, componenti Symfony Form, Twig, autorizzazioni e traduzioni già presenti.
- Prevedere una pagina guidata con selezione, anteprima e conferma; evitare un'infrastruttura generica per procedure guidate.
- Introdurre una query di anteprima e un comando di accorpamento nel dominio Customer, con handler, DTO ed eccezioni secondo le convenzioni CQRS.
- Condividere le regole fra anteprima ed esecuzione mediante un validatore/servizio concreto, evitando catene di handler e duplicazione dei controlli.
- Concentrare la persistenza in repository DBAL e usare una sola transazione per i dati nativi. Aggiungere ulteriori servizi solo quando separano responsabilità reali o consentono riuso necessario.
- Gestire le categorie native con metodi espliciti. Evitare registry generici di strategie, plugin interni o una classe per ogni tabella senza necessità dimostrata.
- Per i conflitti non gestibili senza ambiguità, mostrare il problema e bloccare l'operazione; evitare un editor di risoluzione dei conflitti nella prima versione.

Riferimenti esistenti: `src/PrestaShopBundle/Controller/Admin/Sell/Customer/CustomerController.php`, `src/Core/Domain/Customer/`, `src/Adapter/Customer/`, `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml` e `.ai/Component/CQRS/CONTEXT.md`.

## Hook e dati esterni

Mantenere come unico nuovo hook richiesto `actionMergeCustomers`, tramite il dispatcher esistente. Non introdurre automaticamente hook aggiuntivi di anteprima/notifica, un registro di compatibilità dei moduli o un protocollo generico di partecipazione.

Scelta concordata per lo step 2: contratto convenzionale con due soli ID. Nomi consigliati: `sourceCustomerId` e `targetCustomerId`. Il modulo gestisce autonomamente i propri dati; nessun rapporto di esiti, dichiarazione di copertura, parametro aggiuntivo o valore di ritorno obbligatorio.

Il comportamento di `classes/Hook.php::callHookOn()` resta un vincolo: eccezioni generiche possono essere intercettate in produzione. Il core non certifica il successo di tutti i moduli e non modifica il dispatcher per rilevare esiti mancanti. Gestire le eccezioni che raggiungono la procedura con i normali meccanismi PrestaShop. Il contratto è documentato nel file 04.

Riferimenti: `src/Adapter/Hook/HookDispatcher.php`, `src/Core/Module/Exception/ModuleErrorInterface.php` e `ModuleErrorException.php`.

Il rilevamento delle tabelle con `id_customer` rimane diagnostico, con esclusione delle tabelle native già gestite. Nessun aggiornamento automatico delle tabelle sconosciute. La checkbox moduli resta obbligatoria e non sostituisce la gestione dei fallimenti noti.

## Elementi da non introdurre senza necessità

- Code asincrone, processi in background, scheduler o avanzamento per lotti.
- Annullamento automatico dell'accorpamento.
- Sincronizzazioni remote e relativi sistemi di compensazione gestiti dal core.
- Nuove configurazioni globali o opzioni per ogni categoria di dati.
- Nuove entità, tabelle o interfacce generiche per anticipare esigenze future.

Mantenere tracciabilità nel logger nativo e protezione dai doppi invii mediante controlli e lock interni alla procedura. Nessun registro persistente dedicato e nessuna nuova tabella: il log non è una prova transazionale né uno stato applicativo. Una sorgente eliminata non viene elaborata nuovamente; non promettere recupero automatico dell'esito dopo una risposta persa.

## Verifiche che restano necessarie

Non semplificare eliminando transazione, rivalidazione finale, controlli multistore, revoca degli accessi sorgente o verifica dei conflitti. È invece concordato di non modificare checkout/pagamenti e non introdurre rilevamento o blocco delle operazioni in corso. I lock interni non bastano a coordinare scritture esterne: avviso e conferma obbligatoria rendono esplicito questo rischio residuo accettato, senza garantire protezione globale dalla concorrenza.

Prima dell'implementazione leggere le direttive applicabili del repository e verificare il codice reale. Seguire naming, registrazione servizi, routing, sicurezza e test del checkout. Nessun override o modifica diretta ai flussi esistenti senza una necessità dimostrata.

Per ogni nuovo componente giustificare in una frase la responsabilità concreta. Scrivere test sulle garanzie funzionali e sui rischi reali, evitando test che ripetono semplicemente l'implementazione.

## Effetto sulla roadmap

Restano i sei step già previsti. Nei primi due ridurre le opzioni e approvare le regole minime; negli step successivi implementare solo quanto serve a quelle regole. I sottostep sono attività di verifica e sviluppo, non impongono altrettante classi o sottosistemi.

Riferimenti: [roadmap](05-roadmap-di-implementazione.md), [regole da approvare](06-regole-funzionali-da-approvare.md) e [hook e limiti dei moduli](04-hook-moduli-rischi-e-test.md).
