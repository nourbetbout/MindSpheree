<?php

namespace App\Repository;

use App\Entity\Post;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\ForumCategory;

/**
 * @extends ServiceEntityRepository<Post>
 */
class PostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Post::class);
    }
    /**
 * @return Post[]
 */
public function searchByQuery(?string $keyword, ?ForumCategory $category, string $sort = 'recent'): array
{
    $qb = $this->createQueryBuilder('p');

    if ($keyword) {
        $qb->andWhere('p.title LIKE :keyword OR p.content LIKE :keyword')
            ->setParameter('keyword', '%'.$keyword.'%');
    }

    if ($category) {
        $qb->andWhere('p.category = :category')
            ->setParameter('category', $category);
    }

    if ($sort === 'top') {
        // For simplicity, we sort by number of comments as a proxy for popularity.
        // For a real "score" sorting, you'd join votes and sum them.
        $qb->addSelect('COUNT(c.id) AS HIDDEN comment_count')
            ->leftJoin('p.comments', 'c')
            ->groupBy('p.id')
            ->orderBy('comment_count', 'DESC');
    } else {
        $qb->orderBy('p.createdAt', 'DESC');
    }

    return $qb->getQuery()->getResult();
}
//    /**
//     * @return Post[] Returns an array of Post objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('p.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Post
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
