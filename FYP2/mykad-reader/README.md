# UserFront MyKad reader bridge

This local Windows helper watches the connected PC/SC reader and reads a card only after insertion. It exposes a small HTTP service on `127.0.0.1:5102` for the Patient UI.

## First-time setup

1. Open a terminal in this folder.
2. Run `npm install` once.
3. Start the helper with `start-reader.bat` (or `npm start`). Keep its window open while using the Patient UI.
4. Open the Patient UI from a local `http://localhost` or `http://127.0.0.1` URL, then insert the MyKad.

The reader must be connected and its PC/SC driver available. The bridge only sends the fields needed for registration (name, IC number, date of birth, gender, address) to the Laravel app. Its temporary reader output and JPN scratch files are removed after each scan. Phone number is collected on the registration form; email is optional.

This bridge is intended for the local kiosk prototype. Do not expose its port to a network or use it as a public service.
