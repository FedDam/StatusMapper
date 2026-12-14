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
  storico le righe con stati interni. Tocca solo le risposte HTML e le esportazioni CSV/Excel dell'elenco ticket (dove cambia solo i nomi), non allegati, JSON e RSS e non i campi dei
  moduli (`<textarea>`, `<input>`), così modificare un testo non salva il nome esterno al posto dell'originale.
- Mail: sopprime la mail di cambio stato verso un ticket in stato interno agli utenti sotto la soglia.
- Non copre: le risposte dell'API REST di Mantis (es. `GET /api/rest/issues/{id}` restituisce lo stato interno), il
  corpo delle altre notifiche (note, modifiche) e i feed RSS. Chi deve non vedere gli stati interni non dovrebbe avere
  token API.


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
