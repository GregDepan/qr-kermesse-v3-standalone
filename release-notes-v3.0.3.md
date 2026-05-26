## 🐛 Corrections critiques - Quota hérité et doublons recherche

### Problèmes résolus

#### 1. Quota hérité entre événements
**Problème :** Quand une famille s'inscrivait à un nouvel événement avec la même adresse email, le scanner affichait le quota restant de l'ancien événement.

**Exemple :**
- Juin 2025 : Quota 4, utilisé 3 → reste 1
- Juin 2026 : Quota 4 (nouvel événement) → affichait 5 (4+1) ❌

**Solution :** Les requêtes SQL filtrent maintenant par **événement actif** en priorité, avec fallback sur l'événement le plus récent.

---

#### 2. Doublons dans la recherche AJAX
**Problème :** Dans l'input de recherche de la fenêtre de scan, un participant apparaissait **plusieurs fois** (une fois par événement).

**Exemple :**
- "Famille Toto" inscrite à 3 événements
- Recherche "toto" → affichait 3 résultats identiques ❌

**Solution :** Ajout de **`GROUP BY p.email`** dans la requête SQL de recherche + filtre par événement actif.

---

### Fichiers modifiés

| Fichier | Fonctions corrigées | Correction |
|---------|---------------------|------------|
| `includes/class-qr-kermesse-scanner.php` | `process_scan()`, `deduct_guests()` | Filtre événement actif + fallback |
| `includes/class-qr-kermesse-public.php` | `ajax_search_participants()` | GROUP BY email + filtre événement actif |
| `includes/class-qr-kermesse-scanner-public.php` | `ajax_scan_code()` | Filtre événement actif + fallback event_id |

---

### Requête SQL corrigée (exemple)

**Avant (doublons) :**
```sql
SELECT id, name, email, qr_code, guest_quota 
FROM participants 
WHERE email LIKE '%toto@email.com%'
→ Retourne 3 lignes si inscrit à 3 événements
```

**Après (unique) :**
```sql
SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, e.name as event_name
FROM participants p
JOIN events e ON p.event_id = e.id
WHERE email LIKE '%toto@email.com%'
  AND e.status = 'active'
  AND e.date_start <= NOW()
  AND e.date_end >= NOW()
GROUP BY p.email  ← CLÉ !
ORDER BY e.date_start DESC
→ Retourne 1 ligne (événement actif seulement)
```

---

### Impact

- ✅ Plus de quota hérité entre événements
- ✅ Recherche AJAX affiche 1 seul résultat par famille
- ✅ Le quota affiché est toujours celui du bon événement
- ✅ Expérience utilisateur nettement améliorée

---

### Tests recommandés

1. **Test quota hérité :**
   - Créer 2 événements avec des dates différentes
   - Ajouter un participant avec le même email aux 2 événements (quota 4 chacun)
   - Scanner le QR code du participant
   - Vérifier que le quota affiché correspond à l'événement actif (4, pas 5)

2. **Test recherche AJAX :**
   - Dans la fenêtre de scan, taper un nom/email
   - Vérifier qu'un participant n'apparaît qu'**une seule fois**
   - Vérifier que le quota affiché est correct

---

**Date :** 10 mai 2026  
**Author :** Greg Depan  
**Fixes :** #1, #2
