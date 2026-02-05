<?php

namespace App\User\Controller;

use App\User\Entity\UserAddress;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API Controller handling user related requests from frontend.
 * All endpoints require authentication.
 */
#[Route('/api/v1/users/me', name: 'api.v1.users.me.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Info', description: 'Endpoints for retrieving user info')]
class UserInfoController extends AbstractController
{
    /**
     * Get user's info
     * @return Response
     */
    #[Route('', name: 'info', methods: ['GET'])]
    #[OA\Get(description: 'Get user info', summary: 'Get user info')]
    public function getUserInfo(): Response
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }

        $userArray = array();
        $userArray['full_name'] = ($user->getFirstName() . ' ' . $user->getLastName());
        $userArray['first_name'] = $user->getFirstName();
        $userArray['last_name'] = $user->getLastName();
        $userArray['roles'] = $user->getRoles();
        $userArray['email'] = $user->getEmail();
        $userArray['plan'] = $user->getPlan();
        return new JsonResponse($userArray, 200);
    }

    /**
     * Get user's address
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/address', name: 'address', methods: ['GET'])]
    #[OA\Get(description: 'Get user address', summary: 'Get user address')]
    public function getAddress(Request $request): JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        if (!$user->getAddress()) {
            return new JsonResponse(['message' => 'No address found'], 404);
        }

        $userAddressArray = array();
        $userAddressArray['address_line'] = $user->getAddress()->getAddressLine();
        $userAddressArray['address_line_2'] = $user->getAddress()->getAddressLine2();
        $userAddressArray['city'] = $user->getAddress()->getCity();
        $userAddressArray['country'] = $user->getAddress()->getCountry();
        $userAddressArray['county'] = $user->getAddress()->getCounty();
        $userAddressArray['post_code'] = $user->getAddress()->getPostCode();

        return new JsonResponse($userAddressArray, 200);
    }

    /**
     * Set user's address
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return Response
     */
    #[Route('/address', name: 'address.set', methods: ['POST'])]
    #[OA\Post(description: 'Set user address', summary: 'Set user address')]
    public function setAddress(Request $request, EntityManagerInterface $em): Response {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        $data = json_decode($request->getContent(), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new JsonResponse(['message' => 'Invalid JSON data'], 400);
        }

        if (!is_array($data)) {
            return new JsonResponse(['message' => 'Invalid array'], 400);
        }

        if(!isset($data['address_line'], $data['city'], $data['country'], $data['post_code'], $data['county'])) {
            return new JsonResponse(['message' => 'Missing required fields', 'data' => $data], 400);
        }

        // Check if user already has an address, otherwise make them one
        $address = $user->getAddress();
        if ($address) {
            $address->setAddressLine($data['address_line']);
            if (isset($data['address_line_2'])) {
                $address->setAddressLine2($data['address_line_2']);
            }
            $address->setCity($data['city']);
            $address->setCountry($data['country']);
            $address->setCounty($data['county']);
            $address->setPostCode($data['post_code']);
            if (isset($data['company_name'])) {
                $address->setCompanyName($data['company_name']);
                if (isset($data['vat_number'])) {
                    $address->setVatNumber($data['vat_number']);
                }
            }
            $user->setAddress($address);
        } else {
            $userAddress = new UserAddress();
            $userAddress->setAddressLine($data['address_line']);
            if (isset($data['address_line_2'])) {
                $userAddress->setAddressLine2($data['address_line_2']);
            }
            $userAddress->setCity($data['city']);
            $userAddress->setCountry($data['country']);
            $userAddress->setCounty($data['county']);
            $userAddress->setPostCode($data['post_code']);
            if (isset($data['company_name'])) {
                $userAddress->setCompanyName($data['company_name']);
                if (isset($data['vat_number'])) {
                    $userAddress->setVatNumber($data['vat_number']);
                }
            }
            $user->setAddress($userAddress);
        }
        $em->persist($user);
        $em->flush();
        return new JsonResponse(['message' => 'Address set'], 200);
    }

    /**
     * Set user's info
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('', name: 'info.set', methods: ['POST'])]
    #[OA\Post(description: 'Set user info', summary: 'Set user info')]
    public function setUserInfo(Request $request, EntityManagerInterface $em) : JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (isset($data['first_name'])) {
            $user->setFirstName($data['first_name']);
        }
        if (isset($data['last_name'])) {
            $user->setLastName($data['last_name']);
        }
        if (isset($data['email'])) {
            $user->setEmail($data['email']);
        }
        $em->persist($user);
        $em->flush();
        return new JsonResponse(['message' => 'User info updated'], 200);
    }
}
