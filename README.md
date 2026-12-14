# StatusMapper

Plugin per MantisBT che mostra uno stato esterno agli utenti con livello di accesso basso, mantenendo lo stato interno visibile ai ruoli tecnici.

## Compatibilita

- MantisBT 2.x (richiede almeno 2.0.0)
- PHP compatibile con la tua installazione MantisBT

## Struttura plugin

La cartella del plugin deve chiamarsi esattamente:

- StatusMapper

e contenere almeno:

- StatusMapper.php
- lang/
- pages/

## Installazione locale

1. Copia la cartella StatusMapper dentro la cartella plugins della tua istanza MantisBT.
2. Accedi a Mantis come amministratore.
3. Vai in Manage -> Manage Plugins.
4. Installa StatusMapper.
5. Apri la pagina di configurazione del plugin per creare le mappature stato.

## Configurazione del plugin

Nella pagina di configurazione puoi creare righe di mapping con:

- progetto (specifico o tutti)
- stato interno
- stato esterno
- soglia massima di visibilita (threshold)

Gli utenti con livello minore o uguale alla soglia vedono lo stato esterno.

Una mappatura di un progetto vale solo nelle pagine di quel progetto (e nelle pagine non legate a un progetto, se
l'utente ha quel livello lì); una mappatura "tutti i progetti" vale ovunque. Per lo stesso stato interno la mappatura
del progetto vince su quella di tutti i progetti. La pagina di configurazione richiede il livello per gestire i plugin
(`manage_plugin_threshold`, di default amministratore).

## Cosa fa e cosa non copre

- Pagine web: sostituisce nomi e colori degli stati interni, toglie dalle tendine degli stati le voci interne e dallo
  storico le righe con stati interni. Tocca solo le pagine HTML e le esportazioni CSV/Excel dell'elenco ticket (dove
  cambia solo i nomi); non tocca allegati, JSON e RSS, né i campi dei moduli (`<textarea>`, `<input>`), così modificare
  un testo non salva il nome esterno al posto dell'originale. I doppioni nelle tendine degli stati li nasconde
  `files/status_dedupe.js` (file esterno: Mantis vieta gli script dentro la pagina).
- API REST di Mantis: nelle risposte JSON (ticket, elenchi, storico) gli stati interni diventano quelli esterni per
  chi è sotto la soglia.
- Mail di cambio stato: non parte se lo stato che l'utente vede non cambia, cioè se il vecchio e il nuovo stato,
  mappati, mostrano lo stesso nome (es. TEST IN CORSO INTERNO → COMPLETATO INTERNO, entrambi IN LAVORAZIONE, oppure
  IN LAVORAZIONE → TEST IN CORSO INTERNO). Lo stato precedente viene letto dallo storico del ticket.
- Testo di tutte le mail: i nomi degli stati interni diventano quelli esterni per il destinatario.
- Non copre: `GET /api/rest/config?option=status_enum_string` (elenco grezzo degli stati), i feed RSS, e il
  Riepilogo/filtri, dove due stati interni mappati sullo stesso esterno compaiono come due righe uguali.

Provato il 2026-12-14 su MantisBT 2.28.3 in Docker (aggiornamento dalla 1.0.0, mappature di produzione, pagine,
CSV, API REST, mail in coda con `email_send_using_cronjob`).

## API REST (dalla 1.1.0)

L'output buffer cambia solo le pagine HTML: le API REST di Mantis vedono gli stati senza le etichette della pagina.
Per i client API il plugin espone:

```
GET /api/rest/plugins/StatusMapper/statuses?project_id=34&lang=italian
Authorization: <token API>
```

`project_id` e `lang` sono facoltativi (default: tutti i progetti, lingua dell'utente). Per ogni stato restituisce
`id`, `name` (nome interno), `label` (come nella pagina web), `color`, `transitions` (stati raggiungibili dal flusso)
e `mapping` (`external_status` e `threshold` della mappatura del plugin, o `null`).

Risponde 403 agli utenti soggetti a una mappatura sul progetto (vedrebbero gli stati interni che il plugin nasconde
loro) e a chi non ha accesso al progetto.

Richiede MantisBT con API REST per i plugin (`EVENT_REST_API_ROUTES`, `plugin_route_group()`).
