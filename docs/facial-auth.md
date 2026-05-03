# Authentification faciale optionnelle

## Architecture

- Le navigateur capture la webcam avec WebRTC.
- `face-api.js` extrait un descriptor facial de 128 nombres.
- Symfony stocke uniquement ce descriptor JSON dans `users.face_descriptor`.
- Aucune image brute n'est envoyee ni conservee.
- La connexion faciale compare le descriptor capture avec les descriptors actifs en base.
- Si la distance euclidienne est inferieure au seuil serveur, Symfony Security connecte l'utilisateur.

## Workflow inscription/profil

1. L'utilisateur cree son compte avec email et mot de passe.
2. Depuis `/profile`, il peut enregistrer son visage.
3. Le front capture plusieurs descriptors et envoie leur moyenne a `/api/face-auth/enroll`.
4. Symfony valide le CSRF, controle le format, puis active `face_auth_enabled`.

## Workflow connexion

1. Sur `/login`, l'utilisateur choisit email/password ou visage.
2. En mode visage, le navigateur capture un descriptor.
3. Le descriptor est poste a `/api/face-auth/login`.
4. Symfony compare cote serveur et refuse apres trop de tentatives.
5. En cas de match, `Security::login()` authentifie l'utilisateur sur le firewall `main`.

## Securite

- Pas de stockage d'image brute.
- CSRF sur enroll, delete et login facial.
- Seuil de comparaison serveur: `0.48`.
- Limitation simple des tentatives en session.
- Les comptes bloques ou professionnels non valides sont refuses.
- La connexion classique reste disponible.
