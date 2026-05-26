## 🐛 Correction critique

### Problème résolu
Lorsqu'une famille s'inscrivait à un nouvel événement avec la même adresse email, le scanner affichait parfois le quota restant de l'ancien événement au lieu du nouveau.

**Exemple du bug :**
- Juin 2025 : Quota 4, utilisé 3 → reste 1
- Juin 2026 : Quota 4 (nouvel événement) → affichait 5 (4+1) ❌

### Solution implémentée
Les requêtes SQL filtrent maintenant automatiquement par **événement actif** :
1. Priorité aux événements en cours (`status = 'active' AND date_start <= NOW() <= date_end`)
2. Fallback sur l'événement le plus récent (`ORDER BY date_start DESC LIMIT 1`)

### Fichiers modifiés
| Fichier | Fonctions corrigées |
|---------|---------------------|
| `includes/class-qr-kermesse-scanner.php` | `process_scan()`, `deduct_guests()` |
| `includes/class-qr-kermesse-public.php` | `ajax_process_scan()`, `ajax_deduct_guests()` |
| `includes/class-qr-kermesse-scanner-public.php` | `ajax_scan_code()` |

### Impact
- ✅ Plus besoin de sélectionner manuellement l'événement avant chaque scan
- ✅ Le quota affiché est toujours celui du bon événement
- ✅ Expérience utilisateur améliorée

### Tests recommandés
1. Créer 2 événements avec des dates différentes
2. Ajouter un participant avec le même email aux 2 événements (quota 4 chacun)
3. Scanner le QR code du participant
4. Vérifier que le quota affiché correspond à l'événement actif (ou le plus récent)

---

**Date :** 10 mai 2026  
**Author :** Greg Depan
