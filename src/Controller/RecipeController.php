<?php

namespace App\Controller;

use App\Entity\Ingredient;
use App\Entity\NutrientType;
use App\Entity\Rating;
use App\Entity\Recipe;
use App\Entity\RecipeNutrient;
use App\Entity\RecipeType;
use App\Entity\Step;
use App\Repository\NutrientTypeRepository;
use App\Repository\RecipeRepository;
use App\Repository\RecipeTypeRepository;
use App\Repository\RatingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/recipes')]
class RecipeController extends AbstractController
{
    #[Route('', name: 'app_recipe_list', methods: ['GET'])]
    public function index(Request $request, RecipeRepository $recipeRepository): JsonResponse
    {
        $typeId = $request->query->get('type');
        
        $criteria = ['deleted' => false];
        if ($typeId) {
            $criteria['type'] = $typeId;
        }

        $recipes = $recipeRepository->findBy($criteria, ['id' => 'DESC']);

        // Manual serialization to handle structure and avoid loops if not using Groups
        $data = [];
        foreach ($recipes as $recipe) {
            $data[] = $this->serializeRecipe($recipe);
        }

        return $this->json($data);
    }

    #[Route('', name: 'app_recipe_create', methods: ['POST'])]
    public function create(
        Request $request, 
        EntityManagerInterface $entityManager, 
        RecipeTypeRepository $recipeTypeRepository,
        NutrientTypeRepository $nutrientTypeRepository
    ): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Basic Validation
        if (empty($data['title']) || empty($data['number-diner'])) {
            return $this->json(['code' => 400, 'description' => 'Title and number of diners are mandatory'], 400);
        }

        if (empty($data['ingredients']) || count($data['ingredients']) < 1) {
             return $this->json(['code' => 400, 'description' => 'At least one ingredient is required'], 400);
        }

        if (empty($data['steps']) || count($data['steps']) < 1) {
            return $this->json(['code' => 400, 'description' => 'At least one step is required'], 400);
       }

        $recipe = new Recipe();
        $recipe->setTitle($data['title']);
        $recipe->setNumberDiners($data['number-diner']);
        $recipe->setDeleted(false);

        // Set Type
        $type = $recipeTypeRepository->find($data['type-id'] ?? 0);
        if (!$type) {
            return $this->json(['code' => 400, 'description' => 'Invalid Recipe Type'], 400);
        }
        $recipe->setType($type);

        // Ingredients
        foreach ($data['ingredients'] as $ingData) {
            $ingredient = new Ingredient();
            $ingredient->setName($ingData['name']);
            $ingredient->setQuantity($ingData['quantity']);
            $ingredient->setUnit($ingData['unit']);
            $ingredient->setRecipe($recipe);
            $entityManager->persist($ingredient);
            // We don't have addIngredient in Recipe unless generated, strict side is Ingredient usually mappedBy
        }

        // Steps
        foreach ($data['steps'] as $stepData) {
            $step = new Step();
            $step->setStepOrder($stepData['order']);
            $step->setDescription($stepData['description']);
            $step->setRecipe($recipe);
            $entityManager->persist($step);
        }

        // Nutrients
        if (!empty($data['nutrients'])) {
            foreach ($data['nutrients'] as $nutData) {
                $nutType = $nutrientTypeRepository->find($nutData['type-id'] ?? 0);
                if ($nutType) {
                    $nut = new RecipeNutrient();
                    $nut->setQuantity($nutData['quantity']);
                    $nut->setNutrientType($nutType);
                    $nut->setRecipe($recipe);
                    $entityManager->persist($nut);
                }
            }
        }

        $entityManager->persist($recipe);
        $entityManager->flush();

        return $this->json($this->serializeRecipe($recipe));
    }

    #[Route('/{id}', name: 'app_recipe_delete', methods: ['DELETE'])]
    public function delete(int $id, RecipeRepository $recipeRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $recipe = $recipeRepository->find($id);
        if (!$recipe) {
            return $this->json(['code' => 400, 'description' => 'Recipe not found'], 400);
        }

        $recipe->setDeleted(true);
        $entityManager->flush();

        return $this->json($this->serializeRecipe($recipe));
    }

    #[Route('/{id}/rating/{rate}', name: 'app_recipe_rate', methods: ['POST'])]
    public function rate(
        int $id, 
        int $rate, 
        Request $request, 
        RecipeRepository $recipeRepository, 
        RatingRepository $ratingRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse
    {
        if ($rate < 0 || $rate > 5) {
             return $this->json(['code' => 400, 'description' => 'Rate must be between 0 and 5'], 400);
        }

        $recipe = $recipeRepository->find($id);
        if (!$recipe) {
            return $this->json(['code' => 400, 'description' => 'Recipe not found'], 400);
        }

        $ip = $request->getClientIp();
        
        // Check if already voted
        $existing = $ratingRepository->findOneBy(['recipe' => $recipe, 'ipAddress' => $ip]);
        if ($existing) {
             return $this->json(['code' => 400, 'description' => 'You have already rated this recipe'], 400);
        }

        $rating = new Rating();
        $rating->setRating($rate);
        $rating->setIpAddress($ip);
        $rating->setRecipe($recipe);
        
        $entityManager->persist($rating);
        $entityManager->flush();

        return $this->json($this->serializeRecipe($recipe));
    }

    private function serializeRecipe(Recipe $recipe): array
    {
        $ingredients = [];
        foreach ($recipe->getIngredients() as $ingredient) {
            $ingredients[] = [
                'name' => $ingredient->getName(),
                'quantity' => $ingredient->getQuantity(),
                'unit' => $ingredient->getUnit(),
            ];
        }

        $steps = [];
        foreach ($recipe->getSteps() as $step) {
            $steps[] = [
                'order' => $step->getStepOrder(),
                'description' => $step->getDescription(),
            ];
        }

        $nutrients = [];
        foreach ($recipe->getRecipeNutrients() as $nut) {
            $nutrients[] = [
                'id' => $nut->getId(),
                'type' => [
                    'id' => $nut->getNutrientType()->getId(),
                    'name' => $nut->getNutrientType()->getName(),
                    'unit' => $nut->getNutrientType()->getUnit(),
                ],
                'quantity' => $nut->getQuantity(),
            ];
        }
        
        // Rating
        $sum = 0;
        $count = count($recipe->getRatings());
        foreach ($recipe->getRatings() as $r) {
            $sum += $r->getRating();
        }
        $avg = $count > 0 ? $sum / $count : 0;

        return [
            'id' => $recipe->getId(),
            'title' => $recipe->getTitle(),
            'number-diner' => $recipe->getNumberDiners(),
            'type' => [
                'id' => $recipe->getType()->getId(),
                'name' => $recipe->getType()->getName(),
                'description' => $recipe->getType()->getDescription(),
            ],
            'ingredients' => $ingredients,
            'steps' => $steps,
            'nutrients' => $nutrients,
            'rating' => [
                'number-votes' => $count,
                'rating-avg' => round($avg, 1)
            ]
        ];
    }
}
