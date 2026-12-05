# Développement et déploiement

Le [README](../README.md) décrit les installations locales avec SQLite ou PostgreSQL via Docker Compose. Le port web de Compose est lié à l’interface de boucle locale. Le volume `cap_data` conserve les données PostgreSQL à l’arrêt des conteneurs.

Avant un déploiement public, utilisez un serveur de production et une configuration propre à l’environnement, désactivez `APP_DEBUG` et configurez HTTPS, la messagerie, les sauvegardes et les restaurations. Le compte de démonstration s’utilise uniquement en local.
