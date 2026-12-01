# Plan: Extra mixed-role ships (Astrid, Teuta, Manticore, Minotaur Raider)

Scope agreed with the user in conversation (no upstream planner run).

## Scope
1. Astrid (`ship_gen_m_yacht_01_a_macro`) becomes a specialty ship (`astrid`) in `config/ship-types.json`.
2. Teuta (`ship_pir_l_scrapper_01_macro`) and Manticore (`ship_gen_m_tugboat_01_a_macro`) join the transport category via keyword aliases `scrapper` and `tugboat`.
3. Minotaur Raider (`ship_arg_m_bomber_02_a_macro`) joins the transport category via a NEW exact-macro alias section `macroAliases` in `config/ship-types.json` (the `bomber` token would also catch combat gunboats). Approved by the user.
4. `ShipTypeConfig` loads and validates `macroAliases`; exact macros are checked before keyword aliases.
5. Tests, docs (building.md, manifest, cargo-size-reference if generated), changelog under the WIP v3.3.0 entry.

## Out of scope
Okinawa Research (quest ship), Erlking, Sapporo, Asgard, Phoenix and other combat ships.

## Acceptance criteria
- `resolveType` / `resolveMacroKeyword` map the Raider macro to transport/`trans`; other bomber macros stay unmatched.
- Scrapper and tugboat macros resolve to transport.
- Invalid `macroAliases` (not an object, undefined target, empty/invalid macro key) throw `CargoSizeException` naming the file.
- Astrid is exposed by `getSpecialtyShips()`.
