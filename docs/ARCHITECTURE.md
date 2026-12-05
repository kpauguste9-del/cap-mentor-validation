# Architecture du lot
Le navigateur utilise React, TypeScript, shadcn/ui et Tailwind. Inertia transporte les propriétés de page et les erreurs de validation. Le middleware Laravel contrôle la session et la vérification du courriel avant TeacherProfileController. Une écriture SQL atomique crée ou actualise la ligne de profil du compte actif.
