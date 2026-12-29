<?php
declare(strict_types=1);
namespace App\Tests;

use App\Entity\PlanVersion;
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CorporateInsuranceCatalogTest extends WebTestCase
{
    public function testGroupTaxonomyAndLegacyIsolation(): void
    {
        $seen=[];
        foreach(InsuranceGateway::GROUPS as $group=>$definition){
            foreach($definition['categories'] as $category){
                self::assertArrayHasKey($category,InsuranceGateway::CATEGORIES);
                self::assertNotContains($category,$seen);
                self::assertSame($group,InsuranceGateway::groupFor($category));
                $seen[]=$category;
            }
        }
        self::assertCount(4,InsuranceGateway::GROUPS);
        self::assertNull(InsuranceGateway::groupFor('health'));
        self::assertNull(InsuranceGateway::groupFor('business'));
        self::assertSame(['health','business'],array_values(array_diff(array_keys(InsuranceGateway::CATEGORIES),$seen)));
    }

    public function testPublicGroupFiltersAndCorporateOverview(): void
    {
        $client=self::createClient();
        $client->request('GET','/corporate-insurance');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1','Corporate Insurance Management');
        foreach(['personal_life'=>'ชีวิตบุคคล','personal_nonlife'=>'รถยนต์บุคคล','corporate_life'=>'Keyman','corporate_nonlife'=>'ทรัพย์สินองค์กร'] as $group=>$label){
            $crawler=$client->request('GET','/marketplace?group='.$group);
            self::assertResponseIsSuccessful();
            self::assertGreaterThanOrEqual(3,$crawler->filter('.offer-grid .offer')->count());
            self::assertStringContainsString($label,$crawler->filter('.offer-grid')->text());
            self::assertSame(0,$crawler->filter('.offer-grid .offer-label p')->reduce(fn($node)=>str_contains($node->text(),'Demo เดิม'))->count());
        }
        $crawler=$client->request('GET','/marketplace?category=business');
        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(3,$crawler->filter('.offer-grid .offer')->count());
        self::assertStringContainsString('Demo เดิม',$crawler->filter('.offer-grid')->text());
        $client->request('GET','/marketplace?group=corporate_life&category=cyber');
        self::assertResponseStatusCodeSame(400);
        $client->request('GET','/marketplace?group=unknown');
        self::assertResponseStatusCodeSame(400);
        $client->request('GET','/marketplace?group=corporate_nonlife&category=cyber');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.offer-grid','ยังไม่มีแผน');
    }

    public function testCorporateComparisonCannotMixCategories(): void
    {
        $client=self::createClient();
        $repo=self::getContainer()->get(EntityManagerInterface::class)->getRepository(PlanVersion::class);
        $a=$repo->findOneBy(['code'=>'HORIZON-KEYMAN-V1']);
        $b=$repo->findOneBy(['code'=>'LUMINA-KEYMAN-V1']);
        $c=$repo->findOneBy(['code'=>'HORIZON-CORPORATE_PROPERTY-V1']);
        self::assertNotNull($a);self::assertNotNull($b);self::assertNotNull($c);
        $client->request('GET','/marketplace/compare?'.http_build_query(['plans'=>[$a->id,$b->id]]));
        self::assertResponseIsSuccessful();
        $client->request('GET','/marketplace/compare?'.http_build_query(['plans'=>[$a->id,$c->id]]));
        self::assertResponseRedirects('/marketplace');
    }
}
