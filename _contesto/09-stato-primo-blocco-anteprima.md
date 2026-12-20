// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Stato del primo blocco dell'anteprima: 3.1–3.3

Questo documento descrive lo stato e la verifica storica del primo blocco. Per gli sviluppi successivi e la nuova politica di esecuzione dei test da parte dell'utente, vedere il [documento 10](10-stato-secondo-blocco-anteprima.md).

## Completato

- Query `GetCustomerMergePreview`, con ID sorgente/destinazione e `ShopConstraint` esplicito; DTO scalare e interfaccia handler nel dominio Customer.
- Handler `#[AsQueryHandler]`, repository DBAL in sola lettura e validatore condivisibile con la futura esecuzione. Registrazione dei servizi e alias dell'interfaccia handler nel file `src/PrestaShopBundle/Resources/config/services/adapter/customer.yml`.
- Controlli su ID validi e distinti, account esistenti/non eliminati, contesto negozio singolo corrispondente, gruppo senza condivisione clienti e chiave destinazione utilizzabile. Gli account inattivi sono ammessi senza modificarne lo stato.
- Controlli delle relazioni native dirette e indirette fuori shop per entrambi i clienti, mantenendo validi i prezzi specifici globali legittimi. Rilevamento di associazioni ordine/carrello con clienti estranei alla coppia.
- Conteggi delle categorie native, compresi indirizzi eliminati, messaggi delle conversazioni, connessioni e associazioni B2B. Le sessioni da eliminare sono conteggiate separatamente dai dati da trasferire.
- Individuazione di duplicati identici e conflitti su prezzi specifici, profili/associazioni B2B e proprietà extra di proprietà del core. Le proprietà dei moduli non vengono lette per determinarne il contenuto o gli esiti.
- Risultato limitato a identità dei clienti, conteggi, duplicati e codici/categorie di conflitto: nessuna password, chiave, valore extra o contenuto dei record nel DTO.

I conteggi dei dati sorgenti precedono la deduplicazione; i duplicati sono esposti separatamente. `canMerge()` riguarda i controlli nativi attualmente implementati: non certifica compatibilità dei moduli, validità futura dell'anteprima o autorizzazioni della futura interfaccia.

## Precisazione sui gruppi

Il core permette l'assegnazione dei gruppi senza un divieto generale basato sul tipo guest/registrato: riferimento `AddCustomerHandler::assertCustomerCanAccessDefaultGroup()` e form `CustomerType.php`. Il blocco ipotizzato per gruppi tecnici incompatibili non viene quindi applicato sulla sola base dei gruppi predefiniti. Le associazioni vengono unite e i duplicati contati, senza impedire le quattro combinazioni di account concordate.

Il B2B ha invece un vincolo effettivo contro i guest, presente in `src/Adapter/CustomerB2b/Validate/CustomerB2bValidator.php`: un profilo sorgente non può essere trasferito a una destinazione guest. Due profili B2B vengono considerati duplicati solo quando valori e relazioni dipendenti risultano identici, escluse le identità tecniche da rimappare; anche differenze nelle date conservate producono un conflitto, senza perderle silenziosamente.

## Test eseguiti

**47 test, 188 asserzioni, tutti superati**, con PHP 8.1.25, PHPUnit 10.5.63 e Doctrine DBAL 3.9.3. I test repository/handler utilizzano SQLite in memoria e schema isolato; nessun database del negozio viene modificato.

File dei test:

- `tests/Unit/Core/Domain/Customer/Query/GetCustomerMergePreviewTest.php`.
- `tests/Integration/Adapter/Customer/QueryHandler/GetCustomerMergePreviewHandlerTest.php`.

Copertura: quattro combinazioni guest/registrato anche con gruppi predefiniti, e-mail uguali/diverse, destinazione inattiva, ID e scope non validi, clienti inesistenti/eliminati, clienti condivisi con ordini separati, relazioni fuori shop, duplicati e conflitti economici/B2B/extra properties. Il tracciamento SQL verifica che l'anteprima nativa non esegua scritture. Un test compila i servizi dell'anteprima dal vero YAML e verifica l'autoconfigurazione dell'handler CQRS.

Il checkout corrente non contiene `vendor`. Per questa verifica sono state utilizzate in sola lettura le dipendenze disponibili nel checkout locale `PrestaShop-dev-9.2`, con un bootstrap temporaneo che carica le classi applicative dal branch corrente. Il bootstrap è stato rimosso dopo l'esecuzione; nessuna dipendenza è stata installata o copiata nel repository. PHP 8.1 è stato usato per evitare le deprecazioni del driver SQLite delle dipendenze su PHP 8.5.

Con le dipendenze installate e il consueto ambiente di test PrestaShop, i file rientrano nelle suite Unit/Integration esistenti. La verifica con MySQL/MariaDB e un kernel completo del negozio resta da eseguire: la compilazione isolata dei servizi non equivale al bootstrap completo del Back Office.

## Ancora da fare

- Secondo blocco 3.4–3.6 implementato: diagnostica delle tabelle esterne, moduli agganciati e validità/rivalidazione del piano. Successiva verifica dell'utente su MySQL/MariaDB: 61 test e 2015 asserzioni; step 3 concluso. Vedere documento 10 per esito e deprecazioni residue.
- Controlli di accesso del dipendente, selettore e interfaccia Back Office nello step 5.
- Comando di trasferimento, aggiornamento delle chiavi, eliminazione sorgente/sessioni, logging e invocazione di `actionMergeCustomers` negli step previsti.

Questo blocco non aggiunge route, pulsanti o form, non invoca il hook e non trasferisce né elimina dati.
