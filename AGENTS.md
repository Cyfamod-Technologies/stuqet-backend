# Backend agent guidance

Read [Stuqet/Stufood registration guide](docs/01-platform-registration-guide.md) before
editing registration, authentication, student email identity, or product/food scope.
It documents the shared endpoint contract, authoritative storage, verification state
machine, migration requirements, and mandatory platform distinctions.

Keep shared seller registration compatible with Stuqet (`business_category=product`)
and Stufood (`business_category=food`). Backend changes alone do not implement mobile
screens. Use isolated databases and fake mail for automated tests.

The same person must be able to reuse their account credentials across both products.
First onboarding to the other platform requires fresh account-email verification
bound to that platform. Existing-account email proof and restricted onboarding
sessions are implemented; complete destination-shop onboarding, multi-shop selection
and full platform activation are not. Preserve this distinction and the original shop.
