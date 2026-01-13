<?php

namespace App\DataFixtures;

use App\Entity\NutrientType;
use App\Entity\RecipeType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // Recipe Types
        $recipeTypes = [
            'Postre' => 'Para endulzar un buen menú',
            'Ensalada' => 'Platos frescos y saludables',
            'Carne' => 'Platos principales de origen animal',
            'Pescado' => 'Platos de mar y río',
            'Potaje' => 'Platos de cuchara tradicionales',
        ];

        foreach ($recipeTypes as $name => $desc) {
            $type = new RecipeType();
            $type->setName($name);
            $type->setDescription($desc);
            $manager->persist($type);
        }

        // Nutrient Types
        $nutrientTypes = [
            'Proteinas' => 'gr',
            'Hidratos de Carbono' => 'gr',
            'Grasas' => 'gr',
            'Sodio' => 'mg',
            'Fibra' => 'gr',
        ];

        foreach ($nutrientTypes as $name => $unit) {
            $nutrient = new NutrientType();
            $nutrient->setName($name);
            $nutrient->setUnit($unit);
            $manager->persist($nutrient);
        }

        $manager->flush();
    }
}
