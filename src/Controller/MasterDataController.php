<?php

namespace App\Controller;

use App\Repository\NutrientTypeRepository;
use App\Repository\RecipeTypeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class MasterDataController extends AbstractController
{
    #[Route('/recipe-types', name: 'app_recipe_types', methods: ['GET'])]
    public function getRecipeTypes(RecipeTypeRepository $recipeTypeRepository): JsonResponse
    {
        return $this->json($recipeTypeRepository->findAll());
    }

    #[Route('/nutrient-types', name: 'app_nutrient_types', methods: ['GET'])]
    public function getNutrientTypes(NutrientTypeRepository $nutrientTypeRepository): JsonResponse
    {
        return $this->json($nutrientTypeRepository->findAll());
    }
}
