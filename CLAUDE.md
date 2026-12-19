# Regler för arbete i ZeeMS

## Git: jobba alltid i `develop`

- All utveckling sker direkt i branchen `develop`. Skapa inga andra brancher
  (inga feature-, `claude/`- eller fix-brancher), om inte användaren uttryckligen
  ber om det i samtalet.
- Börja varje arbete med att gå till `develop` och hämta det senaste:
  `git checkout develop && git pull origin develop`.
- Committa i `develop` och pusha till `develop`: `git push origin develop`.
  Detta är användarens uttryckliga tillåtelse att pusha till `develop`.
- `main` ändras inte direkt. Den uppdateras bara när användaren ber om det.
- Om en session startar på en annan branch: flytta arbetet till `develop`
  (byt branch, eller cherry-picka egna commits dit) och ta bort den lokala
  branchen efteråt.
