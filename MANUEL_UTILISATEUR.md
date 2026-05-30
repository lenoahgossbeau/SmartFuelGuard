# Manuel utilisateur - SmartFuel Guard

## 1. Installation

### Prérequis
- XAMPP (Apache, MySQL, PHP 8+)
- Navigateur web (Chrome, Firefox, Edge)

### Étapes d'installation

1. **Démarrer XAMPP**
   - Lancer Apache et MySQL

2. **Placer le projet**
   - Copier le dossier `SmartFuel` dans `C:\xampp\htdocs\`

3. **Importer la base de données**
   - Ouvrir phpMyAdmin : `http://localhost/phpmyadmin`
   - Créer une base `smartfuelguard`
   - Importer le fichier `database/smartfuel_db.sql`

4. **Configurer la base de données**
   - Modifier `backend/config.php` avec vos identifiants MySQL

5. **Configurer les emails** (optionnel)
   - Voir le fichier `README_EMAIL.md`

6. **Accéder à l'application**
   - `http://localhost/SmartFuel/login.php`

---

## 2. Connexion

| Champ | Valeur par défaut |
|-------|-------------------|
| Email | admin@smartfuelguard.com |
| Mot de passe | admin123 |

---

## 3. Dashboard

Le dashboard affiche :

- **KPI** : Total tanks, Normal, Critical, Empty, Alertes actives
- **Tableau des réservoirs** : Tous les tanks avec leurs données
- **Alertes actives** : Dernières alertes non résolues

Les données sont rafraîchies automatiquement toutes les 30 secondes.

---

## 4. Gestion des réservoirs (Tanks)

- Visualisation de tous les réservoirs
- Détails : ID, type, densité, température, niveau, eau, contaminant, statut
- Barre de progression pour le niveau

---

## 5. Alertes (Alerts)

- Liste de toutes les alertes
- Filtrage par niveau (Critical, Warning)
- Visualisation du message et de la date
- Statut : résolu ou non

---

## 6. Rapports (Reports)

- Génération de rapports (quotidiens, hebdomadaires, mensuels)
- Export CSV

---

## 7. Paramètres (Settings)

- Configuration des seuils d'alerte :
  - Densité min/max
  - Température max
  - Niveau min
  - Eau max
  - Contaminant max

---

## 8. Utilisateurs (Users)

- Gestion des utilisateurs
- Rôles : admin, operator
- Ajout / suppression d'utilisateurs

---

## 9. Configuration email

Pour recevoir des alertes par email :

1. Activer l'authentification à deux facteurs sur Gmail
2. Créer un mot de passe d'application
3. Modifier `backend/config.php` avec :
   - `MAIL_USERNAME` = votre email
   - `MAIL_PASSWORD` = mot de passe d'application

---

## 10. Dépannage

| Problème | Solution |
|----------|----------|
| Page blanche | Vérifier que Apache est démarré |
| Erreur base de données | Vérifier les identifiants dans config.php |
| Pas d'alertes email | Vérifier la configuration SMTP |
| Données absentes | Vérifier que la table `iot` contient des données |

---

**Support :** Contacter l'équipe SmartFuel

© 2026 SmartFuel Guard - Tous droits réservés
